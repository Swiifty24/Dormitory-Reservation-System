<?php
// icon('pending') or icon('rooms', 'ic-lg')
function icon(string $name, string $extra = ''): string {
    return '<svg class="ic ' . htmlspecialchars($extra, ENT_QUOTES, 'UTF-8')
        . '" aria-hidden="true"><use href="/images/icons.svg#i-'
        . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . '"/></svg>';
}
