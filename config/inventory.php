<?php

return [
    /*
     * Inventory uses a fixed, configured unit list. Units are deliberately not
     * a separate admin entity; procurement owns the richer unit-of-measure
     * catalogue when one is eventually required.
     */
    'units' => [
        'pcs',
        'box',
        'kg',
        'meter',
        'set',
        'ream',
    ],
];
