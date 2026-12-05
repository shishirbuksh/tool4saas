<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Category partner map
|--------------------------------------------------------------------------
|
| Drives the cross-category half of the "related tools" block. Cross-category
| links are chosen from these partners only, in this order, so a PDF page
| never ends up linking to a calorie calculator just because both descriptions
| happen to contain the word "split".
|
| Order matters: earlier partners fill the block first. Keep the map roughly
| symmetric (if A lists B, B should usually list A). Categories with eight or
| more indexable tools never read this map: they fill both blocks internally.
|
*/

return [
    'text-documents' => ['business', 'seo', 'developer'],
    'business' => ['calculators', 'pdf', 'text-documents'],
    'developer' => ['converters', 'seo', 'generators', 'text-documents'],
    'converters' => ['developer', 'pdf', 'images-design'],
    'generators' => ['developer', 'seo', 'images-design'],
    'images-design' => ['pdf', 'seo', 'converters', 'generators'],
    'pdf' => ['images-design', 'converters', 'business'],
    'calculators' => ['finance', 'health', 'converters'],
    'finance' => ['calculators', 'business'],
    'health' => [],
    'seo' => ['text-documents', 'images-design', 'developer'],
    'time' => ['developer'],
];
