<svg viewBox="0 0 32 32" width="32" height="32" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true">
@if($icon==='digital')<rect x="8" y="2" width="16" height="28" rx="3"/><path d="M13 6h6m-5 20h4M12 15l3 3 6-7"/>
@elseif($icon==='card')<rect x="2" y="6" width="28" height="20" rx="3"/><path d="M2 12h28M6 21h7"/>
@elseif($icon==='minipay')<path d="M5 8V5h21v4M5 8h23v20H4V8h1Z"/><path d="M20 15h10v8H20zM24 19h2"/>
@else<rect x="2" y="7" width="28" height="18" rx="2"/><circle cx="16" cy="16" r="5"/><path d="M6 13v6m20-6v6"/>@endif
</svg>
