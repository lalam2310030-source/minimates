{{-- Original vector objects. Gradients and bevels provide depth without WebGL. --}}
<svg viewBox="0 0 480 480" fill="none" xmlns="http://www.w3.org/2000/svg" focusable="false" aria-hidden="true">
    <defs>
        <linearGradient id="metal-{{ $objectId }}" x1="90" y1="80" x2="390" y2="390" gradientUnits="userSpaceOnUse"><stop stop-color="#fff"/><stop offset=".2" stop-color="#dfe3e6"/><stop offset=".34" stop-color="#777f88"/><stop offset=".46" stop-color="#f9fafb"/><stop offset=".58" stop-color="#a6aeb7"/><stop offset=".74" stop-color="#fff"/><stop offset=".88" stop-color="#767f87"/><stop offset="1" stop-color="#d2d9df"/></linearGradient>
        <linearGradient id="edge-{{ $objectId }}" x1="100" y1="100" x2="350" y2="420" gradientUnits="userSpaceOnUse"><stop stop-color="#616870"/><stop offset=".48" stop-color="#b8c0c9"/><stop offset="1" stop-color="#333940"/></linearGradient>
        <linearGradient id="glass-{{ $objectId }}" x1="140" y1="190" x2="340" y2="400" gradientUnits="userSpaceOnUse"><stop stop-color="#fefeff"/><stop offset=".35" stop-color="#cbd9de"/><stop offset=".68" stop-color="#768d98"/><stop offset="1" stop-color="#dde9ed"/></linearGradient>
    </defs>
    <g stroke-linejoin="round">
    @if($kind === 'home')
        <path d="M82 227 240 80 400 226v168a22 22 0 0 1-22 22H104a22 22 0 0 1-22-22Z" fill="url(#edge-{{ $objectId }})" transform="translate(8 9)"/>
        <path d="M82 227 240 80 400 226v168a22 22 0 0 1-22 22H104a22 22 0 0 1-22-22Z" fill="url(#metal-{{ $objectId }})" stroke="#fafbff" stroke-width="3"/>
        <path d="m62 230 178-166 178 166-28 29L240 120 90 259Z" fill="url(#metal-{{ $objectId }})" stroke="#6b737c" stroke-width="2"/>
        <rect x="201" y="276" width="78" height="140" rx="8" fill="#252a30"/>
        <rect x="116" y="259" width="58" height="67" rx="8" fill="url(#glass-{{ $objectId }})" stroke="#f5f5f5" stroke-width="4"/>
        <rect x="306" y="259" width="58" height="67" rx="8" fill="url(#glass-{{ $objectId }})" stroke="#f5f5f5" stroke-width="4"/>
        <circle cx="261" cy="351" r="6" fill="#ff1535"/>
        <path d="m240 145 52 48h-104Z" fill="#e3e7ec" opacity=".8"/>
    @elseif($kind === 'cleaning')
        <path d="M180 161h112v54l33 52 24 124c4 18-8 29-27 29H151c-19 0-31-11-27-29l24-124 32-52Z" fill="url(#glass-{{ $objectId }})" stroke="#edf5f7" stroke-width="3"/>
        <path d="M177 152v-33h101l54 22-16 38-40-20v29H177Z" fill="url(#metal-{{ $objectId }})" stroke="#666f77" stroke-width="2"/>
        <path d="m278 160 23 54-19 9-26-52" fill="url(#edge-{{ $objectId }})"/>
        <rect x="144" y="287" width="186" height="79" rx="5" fill="#ff1535"/>
        <path d="m222 302 9 17 18 7-18 7-9 18-7-18-18-7 18-7Z" fill="#fff"/>
        <path d="M169 268 149 386" stroke="white" stroke-width="9" stroke-linecap="round" opacity=".7"/>
        <path d="m333 102 10 18 19 9-19 8-10 19-8-19-19-8 19-9Z" fill="url(#metal-{{ $objectId }})"/>
    @elseif($kind === 'plumbing')
        <path d="M302 72c-53-11-102 35-93 86L84 286a34 34 0 0 0 48 48l128-126c51 9 97-40 85-92l-49 50-43-44Z" fill="url(#edge-{{ $objectId }})" transform="translate(8 12)"/>
        <path d="M302 72c-53-11-102 35-93 86L84 286a34 34 0 0 0 48 48l128-126c51 9 97-40 85-92l-49 50-43-44Z" fill="url(#metal-{{ $objectId }})" stroke="#f1f5f8" stroke-width="3"/>
        <path d="m127 285 105-105" stroke="#f7fafb" stroke-width="12" stroke-linecap="round"/>
        <circle cx="112" cy="308" r="13" fill="#424952" stroke="#e6ebf0" stroke-width="4"/>
        <path d="M345 294c0 0-36 43-36 64a36 36 0 0 0 72 0c0-21-36-64-36-64Z" fill="url(#glass-{{ $objectId }})"/>
    @elseif($kind === 'electrical')
        <path d="M173 185h134v72a67 67 0 0 1-134 0Z" fill="url(#edge-{{ $objectId }})" transform="translate(8 8)"/>
        <rect x="192" y="94" width="24" height="104" rx="10" fill="url(#metal-{{ $objectId }})" stroke="#fafafa" stroke-width="2"/>
        <rect x="265" y="94" width="24" height="104" rx="10" fill="url(#metal-{{ $objectId }})" stroke="#fafafa" stroke-width="2"/>
        <path d="M173 185h134v72a67 67 0 0 1-134 0Z" fill="url(#metal-{{ $objectId }})" stroke="#f1f5f8" stroke-width="3"/>
        <path d="M240 326v29c0 59 98 17 98 78" stroke="#5b6167" stroke-width="23" stroke-linecap="round"/>
        <path d="m245 213-23 35h18l-6 33 28-41h-20Z" fill="#ff1535"/>
    @else
        <rect x="75" y="147" width="330" height="170" rx="28" fill="url(#edge-{{ $objectId }})" transform="translate(5 10)"/>
        <rect x="75" y="147" width="330" height="170" rx="28" fill="url(#metal-{{ $objectId }})" stroke="#f8fafc" stroke-width="3"/>
        <path d="M100 255h280v35H100Z" fill="#343b42"/>
        <path d="M110 267h260M110 279h260" stroke="#aab4bd" stroke-width="3"/>
        <rect x="334" y="182" width="35" height="12" rx="5" fill="#ff1535"/>
        <path d="M160 345v42m80-42v65m80-65v42" stroke="url(#metal-{{ $objectId }})" stroke-width="13" stroke-linecap="round"/>
    @endif
    </g>
</svg>
