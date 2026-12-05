{{-- MARKER-SCREEN-GUIDE: a screen guide is drawn in its own editor, not here. --}}
<div style="padding:16px;font-size:13px;line-height:1.6">
  <p style="margin:0 0 10px">This is a screen guide: one screenshot with numbered steps on it. It's edited in the guide editor, where you draw the steps on the picture.</p>
  <a href="{{ \App\Filament\Pages\HelpGuideEditor::getUrl(['article' => $section->page_id]) }}"
     style="display:inline-block;padding:7px 12px;border-radius:8px;background:var(--ia-violet);color:var(--ia-accent-text);text-decoration:none;font-weight:600">Open the guide editor</a>
</div>
