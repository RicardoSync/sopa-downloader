<?php
/**
 * Logo de Sopa en línea (de marca/1-maestros). El texto "sopa" usa currentColor:
 * tinta sobre fondo claro y blanco sobre fondo oscuro, según la regla de contraste.
 * Variables: $logo = 'horizontal' | 'stacked' | 'symbol'; $logoClass = clases extra.
 */
$logo ??= 'horizontal';
$logoClass ??= '';
$view = ['horizontal' => '0 0 749 256', 'stacked' => '0 0 473 440', 'symbol' => '0 0 256 256'][$logo];
$dx = $logo === 'stacked' ? 108.5 : 0;
?>
<svg class="sopa-logo sopa-logo-<?= $logo ?> <?= $logoClass ?>" xmlns="http://www.w3.org/2000/svg" viewBox="<?= $view ?>" role="img" aria-label="Sopa">
    <g transform="translate(<?= $dx ?> 0)">
        <path fill="#1F9E6E" d="M 31 136 L 99 136 L 128 165 L 157 136 L 225 136 A 97 97 0 0 1 31 136 Z"/>
        <path fill="#F4C430" d="M 112 22 L 144 22 L 144 96 L 180 96 L 128 148 L 76 96 L 112 96 Z"/>
    </g>
    <?php if ($logo !== 'symbol'): ?>
    <g transform="translate(<?= $logo === 'stacked' ? '20 210' : '300 0' ?>)" fill="currentColor">
        <path transform="translate(-563 0)" d="M 636 99.5 L 619 104.5 C 616 95.5 610 91 601 91 C 590 91 584 96 584 103 C 584 111 591 115 607 118.5 C 628 123 640 132 640 151 C 640 170 624 180.5 602 180.5 C 581 180.5 567 170.5 563 154.5 L 580 149.5 C 583 160 591 165 602 165 C 614 165 622 160 622 152 C 622 143.5 615 139 599 135.5 C 578 131 566 120 566 103.5 C 566 86 580 75.5 601 75.5 C 619 75.5 632 84.5 636 99.5 Z"/>
        <path fill-rule="evenodd" d="M 197 128 A 51 51 0 1 1 95 128 A 51 51 0 1 1 197 128 Z M 179 128 A 33 33 0 1 0 113 128 A 33 33 0 1 0 179 128 Z"/>
        <path d="M 213 78 H 231 V 222 H 213 Z"/>
        <path fill-rule="evenodd" d="M 315 128 A 51 51 0 1 1 213 128 A 51 51 0 1 1 315 128 Z M 297 128 A 33 33 0 1 0 231 128 A 33 33 0 1 0 297 128 Z"/>
        <path fill-rule="evenodd" d="M 433 128 A 51 51 0 1 1 331 128 A 51 51 0 1 1 433 128 Z M 415 128 A 33 33 0 1 0 349 128 A 33 33 0 1 0 415 128 Z"/>
        <path d="M 415 78 H 433 V 178 H 415 Z"/>
    </g>
    <?php endif; ?>
</svg>
<?php unset($logo, $logoClass, $view, $dx); ?>
