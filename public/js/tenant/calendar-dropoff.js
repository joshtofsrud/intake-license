/**
 * Drop-off calendar — drag-to-reschedule + drag-to-reassign + click-to-open-drawer.
 *
 * Two view modes (window.CAL_DROPOFF_BOOT.view):
 *   - 'day':  per-resource swimlanes within today; drag between columns
 *             reassigns the appointment to a different resource.
 *   - 'week': resource rows × day columns; drag between cells changes
 *             EITHER date OR resource (or both, if dragged diagonally).
 *
 * Click on a card opens the shared appointment drawer (window.ApptDrawer.open).
 * Drag and click are disambiguated via SortableJS lifecycle: onEnd flips a
 * short-lived flag that the click handler checks, so a drag-end doesn't fire
 * a drawer open.
 */
( function () {
  'use strict';

  var boot = window.CAL_DROPOFF_BOOT;
  if ( !boot ) return;

  // Drag-vs-click flag. Set true by Sortable's onEnd; cleared on next tick.
  // The click event fires AFTER onEnd in Sortable's lifecycle, so this works.
  var justDragged = false;

  document.addEventListener( 'DOMContentLoaded', function () {
    // cards open their drawer (and Claim works) whether or not dragging is
    // available: the drag library comes from a CDN and can fail to load.
    initClickHandler();
    if ( !window.Sortable ) {
      console.warn( 'calendar-dropoff: SortableJS not loaded; drag is off, clicks still work' );
      return;
    }

    // touch-primary devices never drag. SortableJS grabs
    // cards on touch with no hold, which made accidental reschedules from a
    // phone trivially easy. Taps still open the drawer; mobile reschedules
    // from the appointment page. Desktop drag unchanged.
    var touchPrimary = window.matchMedia && window.matchMedia('(pointer: coarse)').matches;
    if ( !touchPrimary ) {
      if ( boot.view === 'day' )  initDayView();
      if ( boot.view === 'week' ) initWeekView();
    }
  } );

  // ------------------------------------------------------------------
  // Day view: each resource column is a Sortable list. Cards drag
  // between columns to reassign resource_id; date stays fixed.
  // ------------------------------------------------------------------
  function initDayView() {
    var columns = document.querySelectorAll( '.cal-dropoff-col-body' );
    columns.forEach( function ( col ) {
      Sortable.create( col, {
        // MARKER-RESOURCE-TYPES: the Unassigned column hands cards out, takes none back
        group: col.classList.contains( 'no-drop' ) ? { name: 'cal-dropoff-day', put: false } : 'cal-dropoff-day',
        animation: 150,
        ghostClass: 'sortable-ghost',
        chosenClass: 'sortable-chosen',
        onEnd: function ( evt ) {
          markDragged();
          if ( evt.from === evt.to && evt.oldIndex === evt.newIndex ) return;
          var card        = evt.item;
          var apptId      = card.dataset.appointmentId;
          var newResource = evt.to.dataset.resourceId;
          var date        = evt.to.dataset.date;
          reschedule( apptId, date, newResource, card, evt.from, evt.to );
        }
      } );
    } );
  }

  // ------------------------------------------------------------------
  // Week view: every (resource × day) cell is a Sortable. Cards drag
  // anywhere in the grid; both date and resource may change in one drop.
  // ------------------------------------------------------------------
  function initWeekView() {
    var cells = document.querySelectorAll( '.cal-week-cell' );
    cells.forEach( function ( cell ) {
      Sortable.create( cell, {
        group: cell.classList.contains( 'no-drop' ) ? { name: 'cal-dropoff-week', put: false } : 'cal-dropoff-week',
        animation: 150,
        ghostClass: 'sortable-ghost',
        chosenClass: 'sortable-chosen',
        emptyInsertThreshold: 12,
        onEnd: function ( evt ) {
          markDragged();
          if ( evt.from === evt.to && evt.oldIndex === evt.newIndex ) return;
          var card        = evt.item;
          var apptId      = card.dataset.appointmentId;
          var newResource = evt.to.dataset.resourceId;
          var newDate     = evt.to.dataset.date;
          reschedule( apptId, newDate, newResource, card, evt.from, evt.to );
        }
      } );
    } );
  }

  // Mark that a drag just ended. Clear on the next macrotask so the
  // click event that immediately follows is suppressed, but a subsequent
  // intentional click (even within the same second) goes through.
  function markDragged() {
    justDragged = true;
    setTimeout( function () { justDragged = false; }, 0 );
  }

  // ------------------------------------------------------------------
  // Click handler — open drawer on card click. Suppressed if a drag
  // just ended. Modifier keys (cmd/ctrl/shift, middle-click) fall
  // through so power users can still get default behavior if we ever
  // add an href.
  // ------------------------------------------------------------------
  function initClickHandler() {
    document.addEventListener( 'click', function ( e ) {
      if ( justDragged ) return;
      if ( e.metaKey || e.ctrlKey || e.shiftKey || e.button === 1 ) return;

      // MARKER-RESOURCE-TYPES: Claim moves a pool ticket to your own column
      var claimBtn = e.target.closest( '[data-claim]' );
      if ( claimBtn ) {
        e.preventDefault();
        e.stopPropagation();
        claim( claimBtn );
        return;
      }

      var card = e.target.closest( '.cal-dropoff-card, .cal-week-card' );
      if ( !card ) return;

      var apptId = card.dataset.appointmentId;
      if ( !apptId ) return;

      e.preventDefault();

      if ( !window.ApptDrawer || typeof window.ApptDrawer.open !== 'function' ) {
        console.warn( 'calendar-dropoff: ApptDrawer not loaded' );
        return;
      }

      var fullUrl = card.dataset.fullUrl || null;
      window.ApptDrawer.open( apptId, fullUrl );
    } );
  }

  function claim( btn ) {
    if ( btn.disabled || !boot.claimUrl ) return;
    btn.disabled = true;
    btn.textContent = 'Claiming…';
    var fd = new FormData();
    fd.append( '_token', boot.csrf );
    fd.append( 'appointment_id', btn.getAttribute( 'data-claim' ) );
    fetch( boot.claimUrl, {
      method:  'POST',
      body:    fd,
      headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
    } )
      .then( function ( r ) { return r.json(); } )
      .then( function ( resp ) {
        if ( resp && resp.ok ) {
          if ( window.IntakeToast ) window.IntakeToast.success( resp.message );
          setTimeout( function () { window.location.reload(); }, 600 );
          return;
        }
        btn.disabled = false;
        btn.textContent = 'Claim';
        var msg = ( resp && resp.message ) ? resp.message : 'Could not claim that ticket.';
        if ( window.IntakeToast ) window.IntakeToast.error( msg );
        if ( resp && resp.action_url ) {
          setTimeout( function () { window.location.href = resp.action_url; }, 1800 );
        }
      } )
      .catch( function () {
        btn.disabled = false;
        btn.textContent = 'Claim';
        if ( window.IntakeToast ) window.IntakeToast.error( 'Network error — try again.' );
      } );
  }

  // Helpers for the empty-state ghost ("No appointments yet"). The column
  // body already contains the placeholder DIV (rendered by Blade when the
  // column is empty), but SortableJS just shuffles cards in/out without
  // touching the placeholder. We toggle it imperatively here.
  //
  // Called for both views. It used to assume the day view: it looked for
  // `.cal-dropoff-card` children, which week cells never have, so hasCards
  // was always false there and it appended a day-view "No appointments yet"
  // block into cells that plainly had appointments in them — once per drag,
  // accumulating. Week cells hold `.cal-week-card` and have no text
  // placeholder at all, just a flex spacer.
  function refreshEmptyState( colEl ) {
    if ( !colEl ) return;
    if ( colEl.classList.contains( 'cal-week-cell' ) ) {
      refreshWeekCell( colEl );
      return;
    }
    refreshDayColumn( colEl );
  }

  function refreshDayColumn( colEl ) {
    var placeholder = colEl.querySelector( ':scope > .cal-dropoff-empty' );
    var hasCards = colEl.querySelector( ':scope > .cal-dropoff-card' ) !== null;
    if ( hasCards && placeholder ) {
      placeholder.remove();
    } else if ( !hasCards && !placeholder ) {
      var div = document.createElement( 'div' );
      div.className = 'cal-dropoff-empty';
      div.innerHTML =
        '<div>No appointments yet.</div>' +
        '<div class="cal-dropoff-empty-hint-desktop">Drag a card here to assign.</div>' +
        '<div class="cal-dropoff-empty-hint-mobile">Tap + below to add one.</div>';
      colEl.appendChild( div );
    }
  }

  // Week cell: no text placeholder, a spacer when empty, and a count badge
  // that nothing was updating — the number in the corner kept whatever the
  // server rendered at page load, so it lied after every move.
  function refreshWeekCell( cellEl ) {
    // Clear any day-view placeholder a previous drag injected here.
    var stray = cellEl.querySelectorAll( ':scope > .cal-dropoff-empty' );
    for ( var i = 0; i < stray.length; i++ ) { stray[ i ].remove(); }

    // MARKER-CAPACITY-SPOTS: spots, not cards — a two-item booking takes two
    var count   = 0;
    cellEl.querySelectorAll( ':scope > .cal-week-card' ).forEach( function ( c ) {
      count += Math.max( 1, parseInt( c.getAttribute( 'data-weight' ) || '1', 10 ) || 1 );
    } );
    var spacer  = cellEl.querySelector( ':scope > .cal-week-cell-empty' );
    var badge   = cellEl.querySelector( ':scope > .cal-week-cell-count' );
    var capAttr = cellEl.getAttribute( 'data-cap' );
    var cap     = ( capAttr === null || capAttr === '' ) ? null : parseInt( capAttr, 10 );

    if ( count > 0 ) {
      if ( spacer ) spacer.remove();
      if ( !badge ) {
        badge = document.createElement( 'div' );
        badge.className = 'cal-week-cell-count';
        cellEl.insertBefore( badge, cellEl.firstChild );
      }
      badge.innerHTML = count +
        ( cap !== null ? '<span class="cap-of">/' + cap + '</span>' : '' );
    } else {
      if ( badge ) badge.remove();
      if ( !spacer ) {
        var div = document.createElement( 'div' );
        div.className = 'cal-week-cell-empty';
        cellEl.appendChild( div );
      }
    }

    // Over-capacity shading has to follow the new count too.
    if ( cap !== null && count >= cap ) {
      cellEl.classList.add( 'is-full' );
    } else {
      cellEl.classList.remove( 'is-full' );
    }
  }

  function reschedule( apptId, newDate, newResourceId, cardEl, fromCol, toCol ) {
    var fd = new FormData();
    fd.append( '_token', boot.csrf );
    fd.append( 'appointment_id', apptId );
    fd.append( 'new_date', newDate );
    if ( newResourceId ) fd.append( 'new_resource_id', newResourceId );

    // Update empty-state ghosts immediately - optimistic UI. If the request
    // fails, we'll reload to restore truth.
    refreshEmptyState( fromCol );
    refreshEmptyState( toCol );

    fetch( boot.rescheduleUrl, {
      method:  'POST',
      body:    fd,
      headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
    } )
      .then( function ( r ) { return r.json(); } )
      .then( function ( resp ) {
        if ( resp && resp.success ) {
          if ( window.IntakeToast ) {
            window.IntakeToast.success( 'Appointment moved.' );
          }
          return;
        }
        var msg = ( resp && resp.message ) ? resp.message : 'unknown error';
        window.iaSay( 'Could not move that appointment: ' + msg + ' Putting the calendar back…' );
        // let the message be read before the page puts the card back
        setTimeout( function () { window.location.reload(); }, 2200 );
      } )
      .catch( function ( err ) {
        console.error( 'Drop-off reschedule failed:', err );
        window.iaSay( 'Couldn\'t reach Intake, so the move wasn\'t saved. Putting the calendar back…' );
        setTimeout( function () { window.location.reload(); }, 2200 );
      } );
  }

}() );
