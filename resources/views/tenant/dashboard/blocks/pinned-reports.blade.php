{{-- Block: Pinned reports. MARKER-UNIFIED-ADMIN
     The reports this person pinned (Reports > Custom > Share), as one panel
     in a dashboard column. Their own only. A template without this block
     still gets its pins under the page, as before. --}}
@include('tenant.dashboard._pinned_reports', ['rbRail' => true])
