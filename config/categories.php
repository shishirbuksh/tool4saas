<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Category registry
|--------------------------------------------------------------------------
|
| `description` doubles as the hub meta description. Keep it between roughly
| 110 and 160 characters and never quote a tool count: the hub badge, the
| meta title and the ItemList JSON-LD all derive counts at runtime, so a
| hard-coded number drifts out of date as soon as a tool moves category.
|
*/

return [
    [
        'id' => 'text-documents',
        'label' => 'Text & Documents',
        'description' => 'Count words, convert case, compare drafts, clean pasted text and pull email addresses out of prose with private browser-based writing tools.',
        'indexable' => true,
    ],
    [
        'id' => 'business',
        'label' => 'Business & Writing',
        'description' => 'Create invoices, resumes, quotations, receipts and signatures in the browser, with no account and no document uploaded to a server.',
        'indexable' => true,
    ],
    [
        'id' => 'developer',
        'label' => 'Developer Tools',
        'description' => 'Format JSON and SQL, decode JWTs, hash strings, test regex, split subnets and check certificates with developer utilities that run locally.',
        'indexable' => true,
    ],
    [
        'id' => 'converters',
        'label' => 'Converters',
        'description' => 'Convert units, currencies, YAML, JSON, CSV and number systems in a click, with eleven of the twelve converters working fully offline.',
        'indexable' => true,
    ],
    [
        'id' => 'generators',
        'label' => 'Generators',
        'description' => 'Generate strong passwords, UUIDs, barcodes, placeholder copy and business names in the browser, with no sign-up and no stored output.',
        'indexable' => true,
    ],
    [
        'id' => 'images-design',
        'label' => 'Images & Design',
        'description' => 'Generate QR codes, compress and convert images, check contrast, extract colours and inspect EXIF data without sending files anywhere.',
        'indexable' => true,
    ],
    [
        'id' => 'pdf',
        'label' => 'PDF Tools',
        'description' => 'Merge, split and convert PDFs, turn pages into JPG images and extract text, all processed in the browser with no file uploads.',
        'indexable' => true,
    ],
    [
        'id' => 'calculators',
        'label' => 'Calculators',
        'description' => 'Work out percentages, tips, grades, tax and material quantities with everyday calculators that show the formula behind each result.',
        'indexable' => true,
    ],
    [
        'id' => 'finance',
        'label' => 'Finance & Money',
        'description' => 'Model mortgages, repayment schedules, take-home pay, SIP growth, retirement and rent versus buy. Informational estimates, not financial advice.',
        'indexable' => true,
    ],
    [
        'id' => 'health',
        'label' => 'Health & Fitness',
        'description' => 'Estimate BMI, daily calories, hydration, pregnancy dates, sleep timing, cycle dates and one-rep max loads. Screening tools, not medical advice.',
        'indexable' => true,
    ],
    [
        'id' => 'seo',
        'label' => 'SEO & Marketing',
        'description' => 'Generate sitemaps, robots.txt, meta tags, UTM links and FAQ schema, then preview how a snippet looks in search results before publishing.',
        'indexable' => true,
    ],
    [
        'id' => 'time',
        'label' => 'Time & Date',
        'description' => 'Calculate age, date differences, timezone conversions and Unix timestamps, or run a stopwatch and Pomodoro timer in the browser.',
        'indexable' => true,
    ],
];
