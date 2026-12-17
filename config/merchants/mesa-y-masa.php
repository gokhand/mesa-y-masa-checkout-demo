<?php
// MESA Y MASA (CONFIGURABLE): the merchant's choices, as settings rather than code.
// Another PartnerCo merchant gets its own file like this and reuses the same connector.
// Each value is an assumption to confirm in discovery.
return [
    // When to take the money: 'on_dispatch' = approve now, capture when the order ships.
    //                          'on_order'    = capture straight away.
    'capture' => 'on_dispatch',

    // Brand colour for the embedded payment form.
    'brand_colour' => '#B4452F',

    // One entry per market. Adding France was configuration, not new code.
    'markets' => [
        'ES' => ['name' => 'España',   'locale' => 'es-ES', 'three_ds' => true],
        'PT' => ['name' => 'Portugal', 'locale' => 'pt-PT', 'three_ds' => true],   // phase 3: MB WAY, Multibanco
        'FR' => ['name' => 'France',   'locale' => 'fr-FR', 'three_ds' => true],   // phase 2: Cartes Bancaires choice
    ],

    'products' => [
        ['sku' => 'OVEN-16',  'name' => 'Horno de pizza 16"', 'price' => 34900],
        ['sku' => 'PASTA-01', 'name' => 'Máquina de pasta',   'price' => 8900],
        ['sku' => 'FLOUR-00', 'name' => 'Harina tipo 00',     'price' => 2450],
    ],
];
