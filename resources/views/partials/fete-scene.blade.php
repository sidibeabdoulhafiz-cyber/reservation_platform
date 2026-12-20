{{-- Scène de Noël posée au-dessus du pied de page : car CotaTrans décoré, sapin, cadeaux et bonhomme de neige. --}}
<div class="fete-scene noprint" aria-hidden="true">
    <svg class="fete-car" viewBox="0 0 270 142" width="270" height="142">
        <svg x="52" y="4" width="34" height="36" color="#d62839"><use href="#f-cadeau"/></svg>
        <svg x="90" y="12" width="26" height="28" color="#2b7fd1"><use href="#f-cadeau"/></svg>
        <path d="M122 40c-5-18 4-26 14-27-2-3-1-6 1-6h8c3 0 3 3 1 6 11 2 18 11 13 27Z" fill="#a8703a"/><path d="M134 13c4 2 8 2 12 0" stroke="#f5b82e" stroke-width="3" stroke-linecap="round"/>
        <svg x="164" y="6" width="32" height="34" color="#1f7a3d"><use href="#f-cadeau"/></svg>
        <path d="M14 54c0-10 6-15 16-15h192c16 0 26 10 30 28l6 28v24c0 5-3 8-8 8H22c-5 0-8-3-8-8Z" fill="#0C4173"/>
        <path d="M14 98h242l2 9v12c0 5-3 8-8 8H22c-5 0-8-3-8-8Z" fill="#FB7212"/>
        <path d="M24 40c20-6 180-6 200 0 6 2 4 5-2 5H28c-7 0-9-3-4-5Z" fill="#fff"/>
        <g fill="#cfe3f5"><rect x="26" y="55" width="36" height="28" rx="5"/><rect x="68" y="55" width="36" height="28" rx="5"/><rect x="110" y="55" width="36" height="28" rx="5"/><rect x="152" y="55" width="36" height="28" rx="5"/><path d="M196 60c0-3 2-5 5-5h20c9 0 15 7 18 17l3 13h-46Z"/></g>
        <path d="M26 73l16-18h9L26 82ZM110 73l16-18h9l-25 27Z" fill="#fff" opacity=".6"/>
        <text x="88" y="118" fill="#fff" font-family="Bricolage Grotesque, Outfit, sans-serif" font-weight="800" font-size="17">CotaTrans</text>
        <path d="M16 92q20 12 40 0t40 0 40 0 40 0 40 0 38 0" stroke="#1f7a3d" stroke-width="5" fill="none"/>
        @foreach ([26, 46, 66, 86, 106, 126, 146, 166, 186, 206, 226, 246] as $k => $x)<circle class="fete-lampe" cx="{{ $x }}" cy="{{ $k % 2 ? 96 : 95 }}" r="3.4" fill="{{ ['#d62839', '#f5b82e', '#fff'][$k % 3] }}" style="animation-delay:-{{ $k * .35 }}s"/>@endforeach
        <circle cx="253" cy="106" r="5" fill="#ffe9a8"/>
        @foreach ([62, 206] as $x)<circle cx="{{ $x }}" cy="125" r="16" fill="#0b1d33"/><circle cx="{{ $x }}" cy="125" r="7" fill="#c9d8ea"/>@endforeach
    </svg>
    <svg class="fete-sapin" viewBox="0 0 100 140" width="100" height="140">
        <rect x="43" y="116" width="14" height="22" fill="#6b3f1d"/>
        <path d="M50 12 74 48H62l22 32H70l24 38H6l24-38H16l22-32H26Z" fill="#1f7a3d"/><path d="M50 12 74 48H62l22 32H70l24 38H50Z" fill="#14532d" opacity=".45"/>
        <path d="M32 46c10 8 24 6 34-2M22 78c16 10 40 8 54-4M14 112c22 8 52 6 70-6" stroke="#f5b82e" stroke-width="3" fill="none" stroke-linecap="round"/>
        @foreach ([[44, 34, '#d62839'], [60, 58, '#FB7212'], [36, 64, '#2b7fd1'], [30, 98, '#d62839'], [54, 92, '#f5b82e'], [72, 100, '#fff']] as $k => [$x, $y, $c])<circle class="fete-lampe" cx="{{ $x }}" cy="{{ $y }}" r="4.5" fill="{{ $c }}" style="animation-delay:-{{ $k * .5 }}s"/>@endforeach
        <path d="m50 0 4 9 9 1-7 6 2 9-8-5-8 5 2-9-7-6 9-1Z" fill="#f5b82e"/>
    </svg>
    <svg class="fete-bonhomme" viewBox="0 0 170 130" width="170" height="130">
        <svg x="0" y="80" width="46" height="48" color="#d62839"><use href="#f-cadeau"/></svg><svg x="46" y="96" width="30" height="32" color="#2b7fd1"><use href="#f-cadeau"/></svg>
        <path d="M100 82 80 66M146 82l18-18M84 69l-7 0M160 68l7 1" stroke="#6b3f1d" stroke-width="4" stroke-linecap="round"/>
        <g fill="#fff" stroke="#d5e1ee" stroke-width="1.5"><circle cx="123" cy="100" r="29"/><circle cx="123" cy="54" r="21"/></g>
        <path d="M104 68c12 8 27 8 38 0l1 8c-12 7-28 7-39 0Z" fill="#d62839"/><path d="M134 73l9 24-10 3-6-24Z" fill="#b3182a"/>
        <circle cx="116" cy="50" r="2.6" fill="#0b1d33"/><circle cx="131" cy="50" r="2.6" fill="#0b1d33"/><path d="M123 56l17 4-17 3Z" fill="#FB7212"/>
        <circle cx="122" cy="92" r="2.8" fill="#0b1d33"/><circle cx="122" cy="104" r="2.8" fill="#0b1d33"/>
        <path d="M108 8h30v24h-30Z" fill="#0b1d33"/><path d="M108 24h30v7h-30Z" fill="#FB7212"/><path d="M99 33h48" stroke="#0b1d33" stroke-width="6" stroke-linecap="round"/>
    </svg>
    <div class="fete-sol"></div>
</div>
