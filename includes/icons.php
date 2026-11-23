<?php
// icon('pending') or icon('rooms', 'ic-lg')
function icon(string $name, string $extra = ''): string {
    return '<svg class="ic ' . htmlspecialchars($extra) . '" aria-hidden="true"><use href="/images/icons.svg#i-' . htmlspecialchars($name) . '"/></svg>';
}
