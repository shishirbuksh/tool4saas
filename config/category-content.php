<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Category hub editorial content
|--------------------------------------------------------------------------
|
| Long-form copy rendered on /category/{id}, below the tool grid. Keeping it
| out of config/categories.php separates registry metadata (used by sitemaps
| and JSON-LD) from editorial content that only the hub page needs.
|
| Every entry must use the real tools in that category. Do not describe a
| tool that is not in config/tools.php, and do not quote a tool count: the
| badge and meta title derive the count at runtime, so prose that repeats a
| number drifts out of date.
|
*/

return [
    'text-documents' => [
        'intro' => [
            'Text is the most common thing people bring to a browser: a draft that needs cleaning, a column of addresses copied out of a spreadsheet, two versions of a contract that have to be compared, or a document that must become Markdown before it goes into a CMS. The utilities here cover that whole loop without an install and without an account.',
            'They work on text you paste or type, so nothing leaves the tab. That matters when the text is a client email list, an unpublished article or an internal report. Once the page has loaded the tools keep working offline, and the results stay on your clipboard rather than in a server log.',
        ],
        'tasks' => [
            [
                'title' => 'Clean up pasted text',
                'tool' => 'word-counter',
                'body' => 'Word Counter reports words, characters, sentences and reading time, Text Tools removes double spaces and sorts or deduplicates lines, and Case Converter normalises capitals before a document is submitted.',
            ],
            [
                'title' => 'Compare two versions',
                'tool' => 'text-diff',
                'body' => 'Text Diff highlights additions and deletions in a single merged view, which is faster than reading a draft and an edited copy side by side looking for the change.',
            ],
            [
                'title' => 'Pull structured data out of prose',
                'tool' => 'email-extractor',
                'body' => 'Email Extractor scans unstructured text, validates each address and removes duplicates, which is usually quicker than cleaning a copied recipient list by hand.',
            ],
            [
                'title' => 'Move writing between formats',
                'tool' => 'markdown-editor',
                'body' => 'Markdown Editor exports semantic HTML, Text to Speech reads a document aloud for proofreading by ear, and Speech to Text dictates it back into editable text.',
            ],
        ],
        'faqs' => [
            [
                'question' => 'Is my text uploaded anywhere?',
                'answer' => 'No. These tools are JavaScript that runs inside your browser. Nothing is transmitted to Tool4SaaS servers, and every page keeps working if the connection drops after it loads.',
            ],
            [
                'question' => 'How large a document can I paste?',
                'answer' => 'Most tools handle several hundred thousand characters comfortably. Book-length input is limited by device memory rather than by the tool, so split a manuscript into chapters if the tab starts to lag.',
            ],
            [
                'question' => 'Which tool should I use for readability?',
                'answer' => 'Word Counter gives word, sentence and paragraph counts plus estimated reading time. Text Summarizer condenses a long piece into bullet points when you only need the argument, not the full text.',
            ],
        ],
    ],

    'business' => [
        'intro' => [
            'Small businesses and freelancers spend a surprising amount of time producing documents that have to look official: invoices, quotations, cover letters, signatures, simple agreements. This category turns each of those into a form. You fill in the details, choose a layout and download a finished file instead of rebuilding a table in a word processor.',
            'Everything is generated in the browser, so client names, rates and addresses never travel to a server. That is usually the deciding factor when a document contains a customer billing address or a candidate salary expectation that should not sit in a third-party log.',
        ],
        'tasks' => [
            [
                'title' => 'Bill a client',
                'tool' => 'invoice-generator',
                'body' => 'Invoice Generator produces a numbered invoice with line items, tax, totals and your business details, ready to save as PDF and send the same day.',
            ],
            [
                'title' => 'Apply for a job',
                'tool' => 'resume-builder',
                'body' => 'Resume Builder and Cover Letter Builder produce the documents, and ATS Resume Checker reviews headings and keywords for the parsing rules applicant tracking systems apply.',
            ],
            [
                'title' => 'Quote or confirm work',
                'tool' => 'document-generator',
                'body' => 'Document Generator covers quotes, receipts and simple agreements, while Commission Calculator works out what a sale is actually worth after the agreed percentage.',
            ],
            [
                'title' => 'Sign and personalise paperwork',
                'tool' => 'signature-maker',
                'body' => 'Signature Maker draws a signature with a mouse, stylus or finger and exports it with a transparent background, so it can be dropped into any document you already use.',
            ],
        ],
        'faqs' => [
            [
                'question' => 'Do I need an account to create an invoice?',
                'answer' => 'No. Open the generator, fill the fields and download the file. There is no sign-up step and no server round-trip, so the document is produced entirely on your device.',
            ],
            [
                'question' => 'Are the generated documents legally valid?',
                'answer' => 'An invoice or receipt is valid when it carries the details your jurisdiction requires, such as tax registration numbers and payment terms. The tools format the document; confirming local requirements remains your responsibility.',
            ],
            [
                'question' => 'Can I reuse the same details next month?',
                'answer' => 'Yes. The fields stay filled while the tab is open, so you can change the date and amounts and download a new copy for each client without retyping your own business information.',
            ],
        ],
    ],

    'developer' => [
        'intro' => [
            'Developer utilities are the ones you look up mid-task: a payload that will not parse, a token you need to inspect, a cron expression a colleague left behind, a subnet that has to be split. Keeping them together means one bookmark instead of a dozen advertising-heavy sites.',
            'Almost every tool here is plain browser JavaScript, so JSON, Base64, hashes, JWTs and configuration files never leave the machine. That matters when the input is production data or a live API key. The SSL certificate checker is the single exception: a browser cannot read another host certificate chain, so that tool sends only a hostname to a server endpoint.',
        ],
        'tasks' => [
            [
                'title' => 'Read and repair data formats',
                'tool' => 'json-formatter',
                'body' => 'JSON Formatter, XML Formatter and SQL Formatter turn dense machine output into something readable and point at the character that broke the parse. Code Minifier does the reverse before a file ships.',
            ],
            [
                'title' => 'Inspect tokens and credentials',
                'tool' => 'jwt-decoder',
                'body' => 'JWT Decoder shows header, payload and expiry without needing the signing secret, Hash Generator produces MD5, SHA-1, SHA-256 and SHA-512 digests, and Password Strength estimates how long a guess would take.',
            ],
            [
                'title' => 'Encode and decode values',
                'tool' => 'base64-tool',
                'body' => 'Base64 Tool, URL Encoder, HTML Entities and AES Encryptor handle the transformations that show up in query strings, headers, templates and configuration files every week.',
            ],
            [
                'title' => 'Check infrastructure and inputs',
                'tool' => 'cron-parser',
                'body' => 'Cron Parser translates a schedule into plain English, Subnet Calculator splits IPv4 ranges, CHMOD Calculator explains permission bits, and SSL Checker reports certificate expiry for a hostname.',
            ],
        ],
        'faqs' => [
            [
                'question' => 'Is it safe to paste a JWT or API key?',
                'answer' => 'Decoding happens inside the page, so the token is not transmitted. Treat the result as sensitive anyway: avoid pasting credentials into a browser profile loaded with untrusted extensions, and never share a screenshot that includes a signature.',
            ],
            [
                'question' => 'Which hash algorithm should I use?',
                'answer' => 'SHA-256 is the sensible default for integrity checks and signatures. MD5 and SHA-1 remain useful for matching legacy checksums, but both are vulnerable to collisions and should not protect anything new.',
            ],
            [
                'question' => 'Why does the SSL checker need a server?',
                'answer' => 'Browser JavaScript cannot open a raw TLS connection to an arbitrary host, so certificate inspection has to happen server-side. Only the hostname you type is sent; no page content, headers or credentials are involved.',
            ],
        ],
    ],

    'converters' => [
        'intro' => [
            'A converter is what you reach for when two systems disagree about format: a spreadsheet that has to become JSON, a configuration file that has to become YAML, a figure in feet that has to become metres before it goes into a report.',
            'Eleven of the twelve tools convert entirely on your device, which is why they keep working offline and why a CSV of customer records never leaves your laptop. The exception is the currency converter, which needs a network connection to fetch reference exchange rates; the amount you type is not transmitted.',
        ],
        'tasks' => [
            [
                'title' => 'Move data between formats',
                'tool' => 'json-csv',
                'body' => 'JSON to CSV, CSV Viewer, JSON to YAML, YAML to JSON and JSON to Excel cover the handoffs that otherwise end in a failed import or an afternoon of copy-paste.',
            ],
            [
                'title' => 'Translate measurements',
                'tool' => 'unit-converter',
                'body' => 'Unit Converter handles length, weight, temperature, area and volume at the precision you choose, which keeps significant figures consistent across a document.',
            ],
            [
                'title' => 'Prepare values for the web',
                'tool' => 'url-parser',
                'body' => 'URL Parser splits a long link into its components, Image to Base64 produces inline data URIs for CSS or HTML, and Number to Words writes an amount out for an invoice or a cheque.',
            ],
            [
                'title' => 'Inspect and package files',
                'tool' => 'zip-creator',
                'body' => 'CSV Viewer reads large delimited files without opening a spreadsheet, ZIP Creator bundles a set of files for delivery, and Morse Translator converts to and from dots and dashes.',
            ],
        ],
        'faqs' => [
            [
                'question' => 'Do conversions round-trip exactly?',
                'answer' => 'Numeric conversions respect the decimal precision you select, but every binary floating-point conversion can drift in the last digits. For money, use the finance calculators instead of converting values by hand.',
            ],
            [
                'question' => 'Can I convert without a connection?',
                'answer' => 'Yes, apart from the currency converter. Load the page once and the other eleven keep working offline, including in a tab with no network at all.',
            ],
            [
                'question' => 'Why does a JSON to CSV export look flattened?',
                'answer' => 'CSV has no concept of nesting, so objects and arrays must be flattened into dotted column names or serialised into a single cell. Check the preview before importing, especially when a value contains commas or quotes.',
            ],
        ],
    ],

    'generators' => [
        'intro' => [
            'Generators produce the small pieces of text that are tedious to invent and risky to reuse: passwords, identifiers, placeholder copy, sample records. Creating them in a browser keeps the output out of logs and stops a real customer record being copied into a test database.',
            'Nine tools cover the common cases, from cryptographically random passwords and UUIDs to barcodes, business names and Lorem Ipsum blocks for layout work.',
        ],
        'tasks' => [
            [
                'title' => 'Create credentials and identifiers',
                'tool' => 'password-generator',
                'body' => 'Password Generator draws from the browser cryptographic random source and reports entropy, UUID Generator produces version 4 identifiers, and OTP Generator mimics six-digit codes for testing a login flow.',
            ],
            [
                'title' => 'Fill a layout with placeholder content',
                'tool' => 'lorem-ipsum',
                'body' => 'Lorem Ipsum and Fake Data Generator produce paragraphs, names, addresses and email addresses so a design can be reviewed before any real content exists. Sample records also let you test a validation rule without copying a real customer row into staging.',
            ],
            [
                'title' => 'Name a product or project',
                'tool' => 'business-name-generator',
                'body' => 'Business Name Generator combines prefixes and suffixes into candidate names, and Slug Generator turns the chosen one into a lowercase, URL-safe string.',
            ],
            [
                'title' => 'Produce something scannable or random',
                'tool' => 'barcode-generator',
                'body' => 'Barcode Generator creates a printable barcode image, while Random Number and Coin Flip give an unbiased result for draws, decisions and test data. Both are useful when a choice has to be provably arbitrary, such as picking a winner or seeding a fixture.',
            ],
        ],
        'faqs' => [
            [
                'question' => 'Are the generated passwords actually random?',
                'answer' => 'Yes. The generator reads from the browser cryptographic random source rather than the predictable Math.random, so the output is suitable for account passwords and API secrets.',
            ],
            [
                'question' => 'Can two UUIDs collide?',
                'answer' => 'A version 4 UUID carries 122 random bits, so a collision is negligible in practice. Duplicate values in a database almost always mean a bug that regenerated the identifier, not bad luck.',
            ],
            [
                'question' => 'Is placeholder text bad for SEO?',
                'answer' => 'It should never reach production. Search engines will index it, and duplicated Latin paragraphs add no value, so replace every Lorem Ipsum block before a page goes live.',
            ],
        ],
    ],

    'images-design' => [
        'intro' => [
            'Images cause most of the practical problems on a website: files too large for an upload form, colours that fail a contrast check, a missing favicon, a format a CMS refuses. This category handles those edits without installing an editor or sending a photograph to a cloud service.',
            'The image operations use the Canvas API, so a photo of a passport, a product shot or an unreleased design never leaves the tab. Metadata inspection and colour extraction read the same local file and produce a report instead of an upload.',
        ],
        'tasks' => [
            [
                'title' => 'Get an image under an upload limit',
                'tool' => 'image-compressor',
                'body' => 'Image Editor compresses, resizes, crops and adds a border while showing the resulting file size, which is the number most application portals actually enforce.',
            ],
            [
                'title' => 'Convert between formats',
                'tool' => 'image-format-converter',
                'body' => 'Image Format Converter moves between JPG, PNG and WebP and can preserve transparency, while SVG Optimizer strips editor metadata from vector files before they ship.',
            ],
            [
                'title' => 'Check colour and accessibility',
                'tool' => 'color-contrast',
                'body' => 'Colour Contrast Checker reports WCAG 2.2 AA and AAA ratios for a text and background pair, and Colour Studio converts between HEX, RGB, HSL, CMYK and OKLCH while showing shades and harmonies.',
            ],
            [
                'title' => 'Inspect metadata and build assets',
                'tool' => 'exif-viewer',
                'body' => 'EXIF Viewer reveals camera settings and GPS coordinates before a photo is published, Favicon Generator produces the icon sizes a browser requests, and QR Code Generator creates codes for links, text and contact details.',
            ],
        ],
        'faqs' => [
            [
                'question' => 'Does compression reduce quality permanently?',
                'answer' => 'Compression rewrites pixels, so a JPEG or WebP export loses some detail and cannot be restored from the compressed file. Keep the original, compress a copy for upload, and re-export from the original when you need another size.',
            ],
            [
                'question' => 'Is it safe to edit a photo of a document here?',
                'answer' => 'The file is read locally with the File API and drawn to a canvas, so it is not uploaded. Strip EXIF data before sharing sensitive photos, because GPS coordinates otherwise travel with the image.',
            ],
            [
                'question' => 'Which format should I use on a website?',
                'answer' => 'WebP is the best default for photographs, PNG for flat graphics and transparency, and SVG for logos and icons. JPEG remains a reliable fallback when a platform refuses WebP.',
            ],
        ],
    ],

    'pdf' => [
        'intro' => [
            'PDF is the format people are forced to use rather than the one they would choose: loan applications, invoices, scanned contracts, a ten-page form that needs one page removed. These four tools cover the operations that come up most often.',
            'Merging, splitting, converting pages to images and extracting text all happen locally with a client-side PDF engine. A signed contract or a bank statement is never uploaded to a processing queue, which is the part most online converters cannot promise.',
        ],
        'tasks' => [
            [
                'title' => 'Combine or reorganise documents',
                'tool' => 'pdf-merge',
                'body' => 'PDF Merge joins several files into one and can extract or reorder pages, which is usually quicker than printing to PDF again from the source application.',
            ],
            [
                'title' => 'Turn pages into images',
                'tool' => 'pdf-to-jpg',
                'body' => 'PDF to JPG renders each page at the DPI you choose, useful for slides, previews or pasting a single page into another document.',
            ],
            [
                'title' => 'Get the text back out',
                'tool' => 'pdf-to-text',
                'body' => 'PDF to Text extracts the selectable text layer into a plain file, which is what you want for search, translation or a diff against another version of the same document.',
            ],
            [
                'title' => 'Build a PDF from images',
                'tool' => 'image-to-pdf',
                'body' => 'Image to PDF combines JPG, PNG and WebP files into one document with control over page size, orientation and margins.',
            ],
        ],
        'faqs' => [
            [
                'question' => 'Are my PDFs uploaded to a server?',
                'answer' => 'No. The file is read into the page and processed by a JavaScript PDF library, so nothing is transmitted. You can confirm it by turning off your connection after the page loads and repeating the operation.',
            ],
            [
                'question' => 'Why does PDF to Text return nothing for a scan?',
                'answer' => 'A scanned page is an image with no text layer, so there is nothing to extract. Text extraction only works on PDFs produced by software that embedded real characters.',
            ],
            [
                'question' => 'Does merging reduce quality?',
                'answer' => 'Merging copies existing pages into a new container, so text and vector content stay intact. Rasterising or recompressing pages would degrade them, which is why the tool avoids that step.',
            ],
        ],
    ],

    'calculators' => [
        'intro' => [
            'Everyday arithmetic is where a small mistake costs the most: a tip split three ways, a discount applied twice, a final grade that decides a scholarship. A calculator that shows its formula is more useful than a result you have to trust.',
            'Fourteen calculators cover percentages, grades, tips, tax, fractions and material estimates. Each one displays the working, so the number can be checked by hand or pasted into a report with the assumption that produced it.',
        ],
        'tasks' => [
            [
                'title' => 'Work out a percentage or a change',
                'tool' => 'percentage-calculator',
                'body' => 'Percentage Calculator and Percentage Change handle increases, decreases and share-of-total questions, including the ambiguous cases people usually get wrong.',
            ],
            [
                'title' => 'Turn marks into a grade',
                'tool' => 'gpa-calculator',
                'body' => 'GPA, Grade Calculator, Final Grade and CGPA to Percentage convert between letter grades, percentages and grade points using the scale you select.',
            ],
            [
                'title' => 'Split a bill or price a discount',
                'tool' => 'tip-calculator',
                'body' => 'Tip Calculator divides a bill by head count, Discount Calculator shows the sale price and the amount saved, and GST Calculator adds or removes tax from a gross figure.',
            ],
            [
                'title' => 'Estimate materials and attendance',
                'tool' => 'concrete-calculator',
                'body' => 'Concrete Calculator turns length, width and depth into cubic yards or metres with a waste allowance, and Attendance Calculator shows how many sessions can still be missed.',
            ],
        ],
        'faqs' => [
            [
                'question' => 'Should I use a calculator or a spreadsheet?',
                'answer' => 'Use a calculator when the inputs are one-off and the formula matters. Use a spreadsheet when you need an audit trail across many rows. The arithmetic is identical; the difference is what you can prove later.',
            ],
            [
                'question' => 'Why do two percentage calculators disagree?',
                'answer' => 'Usually because one applies the percentage to the original value and the other to the updated one. Percentage change measures movement between two numbers, while percentage of measures a share of a single number.',
            ],
            [
                'question' => 'Should I round intermediate results?',
                'answer' => 'Rounding early compounds error, especially across several steps. Keep full precision while working and round only the final figure, then state the rounding you used so the result can be reproduced.',
            ],
        ],
    ],

    'finance' => [
        'intro' => [
            'Loan offers, salary slips and investment projections are hard to compare because the numbers that matter are buried: the effective rate, the total interest, the month a decision breaks even. These calculators surface those figures so two options can be compared on equal terms.',
            'The tools cover mortgages and repayment schedules, take-home pay, tax brackets, retirement and SIP projections, rent versus buy, debt payoff and Indian instruments such as PPF and FD. Salary and debt figures stay in the browser, so a comparison can be run without disclosing anything.',
        ],
        'tasks' => [
            [
                'title' => 'Compare loan offers',
                'tool' => 'mortgage-calculator',
                'body' => 'Mortgage, EMI and Auto Loan calculators produce a full amortisation schedule with total interest and payoff date, and Mortgage Overpayment shows what an extra payment saves.',
            ],
            [
                'title' => 'Understand take-home pay',
                'tool' => 'salary-calculator',
                'body' => 'Salary and Paycheck Calculator breaks gross pay into tax, deductions and net income, while In-Hand Salary India applies current provident fund, professional tax and regime rules.',
            ],
            [
                'title' => 'Plan long-term savings',
                'tool' => 'compound-interest-calculator',
                'body' => 'Compound Interest, SIP, FD, PPF, Retirement and CAGR calculators project growth over time for the contribution schedule and rate you enter.',
            ],
            [
                'title' => 'Decide between two paths',
                'tool' => 'rent-vs-buy-calculator',
                'body' => 'Rent vs Buy, Refinance, Home Affordability and Debt Payoff compare alternatives and show the break-even point rather than a single headline number.',
            ],
        ],
        'faqs' => [
            [
                'question' => 'How accurate are the results?',
                'answer' => 'Each calculator implements the standard published formula, such as the amortisation equation for loans or compound interest at the frequency you choose. Accuracy still depends on your inputs and on rules that change, especially tax bands, so treat projections as estimates.',
            ],
            [
                'question' => 'Do you store my salary or loan details?',
                'answer' => 'No. The values stay in the page and are never sent to a server, which is also why the calculators keep working once the page has loaded without a connection.',
            ],
            [
                'question' => 'Why do two mortgage calculators give different payments?',
                'answer' => 'Differences usually come from how property tax, insurance, mortgage insurance or fees are handled, and from rounding the monthly rate. Compare the amortisation table, not only the headline payment.',
            ],
        ],
        'ymyl' => 'finance',
    ],

    'health' => [
        'intro' => [
            'Health calculators are useful for spotting a trend or preparing questions for an appointment, not for diagnosing anything. Each tool states the formula and the assumptions behind it, so the output can be discussed with a clinician instead of being treated as a verdict.',
            'Seven tools cover body mass index, daily energy needs, hydration, pregnancy dates, sleep timing, cycle prediction and training loads. Weight, cycle dates and medical targets stay in the browser and are not stored or transmitted.',
        ],
        'tasks' => [
            [
                'title' => 'Estimate daily energy needs',
                'tool' => 'calorie-calculator',
                'body' => 'Calorie and Macro Calculator derives basal metabolic rate with the Mifflin-St Jeor equation and applies an activity multiplier for maintenance, cutting or bulking.',
            ],
            [
                'title' => 'Plan hydration',
                'tool' => 'water-intake-calculator',
                'body' => 'Water Intake Calculator scales a baseline by body weight, exercise minutes and climate, then shows the result in cups so the target is easy to track during the day.',
            ],
            [
                'title' => 'Track pregnancy or cycle dates',
                'tool' => 'pregnancy-calculator',
                'body' => 'Pregnancy Due Date uses the last period or conception date to estimate the due date and gestational week, while Period Calculator projects upcoming cycles and the fertile window.',
            ],
            [
                'title' => 'Plan training and sleep',
                'tool' => 'one-rep-max-calculator',
                'body' => 'One-Rep Max estimates a single-rep maximum from a submaximal set and prints percentage training zones, and Sleep Cycle suggests bedtimes in ninety-minute increments with a latency buffer.',
            ],
        ],
        'faqs' => [
            [
                'question' => 'Can I use these numbers instead of seeing a doctor?',
                'answer' => 'No. They are screening and planning aids built on population averages. Symptoms, medication, pregnancy and chronic conditions all change what a number means, so a clinician should interpret it.',
            ],
            [
                'question' => 'Which BMR formula is used?',
                'answer' => 'The calorie calculator uses the Mifflin-St Jeor equation, which current dietetic guidance favours over the older Harris-Benedict formula because it is more accurate for most adults.',
            ],
            [
                'question' => 'Why is my calculated due date different from my scan date?',
                'answer' => 'A due date from the last period assumes a 28-day cycle with ovulation around day 14. Ultrasound measurements date the pregnancy directly, so a clinician will normally prefer the scan estimate.',
            ],
        ],
        'ymyl' => 'health',
    ],

    'seo' => [
        'intro' => [
            'Search settings fail quietly. A canonical that points at the wrong host, a robots.txt rule that blocks a folder by accident, a sitemap full of URLs that return 404 can all cut traffic without a single error message. These utilities let you build and inspect those files before they reach production.',
            'Seven tools cover sitemaps, robots.txt, meta tags, SERP previews, campaign links, FAQ markup and an on-page checklist. They generate text you copy into a project, and nothing about your site is submitted anywhere.',
        ],
        'tasks' => [
            [
                'title' => 'Generate crawl files',
                'tool' => 'sitemap-generator',
                'body' => 'XML Sitemap Generator builds a valid sitemap from a URL list, and Robots.txt Generator writes allow, disallow and sitemap directives, including explicit rules for AI crawlers.',
            ],
            [
                'title' => 'Write and preview metadata',
                'tool' => 'meta-tag-generator',
                'body' => 'Meta Tag Generator produces title, description, Open Graph and Twitter tags, while SERP Preview shows how the snippet truncates at desktop and mobile widths.',
            ],
            [
                'title' => 'Tag campaigns consistently',
                'tool' => 'utm-builder',
                'body' => 'UTM Builder assembles GA4 campaign links with correct encoding, so the same campaign stops appearing three different ways in reports.',
            ],
            [
                'title' => 'Validate markup and content',
                'tool' => 'seo-analyzer',
                'body' => 'FAQ Schema Generator writes FAQPage JSON-LD and checks it for syntax errors, and On-Page SEO Analyzer reviews title length, heading order, keyword density and internal links.',
            ],
        ],
        'faqs' => [
            [
                'question' => 'Is a meta description a ranking factor?',
                'answer' => 'Google uses descriptions to build snippets but does not rank pages on them directly. A clear description still improves click-through, which is why the preview tool focuses on truncation and phrasing rather than keywords.',
            ],
            [
                'question' => 'Should robots.txt block AI crawlers?',
                'answer' => 'That is a business decision. Blocking GPTBot or ClaudeBot keeps content out of those training pipelines, but it also removes any chance of being cited. The generator makes the choice explicit instead of accidental.',
            ],
            [
                'question' => 'How long should a title tag be?',
                'answer' => 'Aim for roughly 50 to 60 characters, or about 580 pixels, so the title is not truncated in results. The generator and the SERP preview show measured width, not only a character count.',
            ],
        ],
    ],

    'time' => [
        'intro' => [
            'Dates are the classic source of off-by-one errors: an age that depends on whether a birthday has already passed, a deadline that skips a weekend, a meeting that lands in the wrong hour after a daylight-saving change.',
            'Six tools handle those cases: age and date arithmetic, timezone conversion, timestamp parsing, a stopwatch and a Pomodoro timer. Calculations follow the browser IANA timezone rules, and everything runs locally with no account.',
        ],
        'tasks' => [
            [
                'title' => 'Work out an age or a gap',
                'tool' => 'age-calculator',
                'body' => 'Age Calculator returns years, months and days plus total weeks and hours, and Date Calculator adds or subtracts days, weeks and months across month-end boundaries. The same arithmetic decides eligibility windows for forms, benefits and school entry.',
            ],
            [
                'title' => 'Convert a timestamp',
                'tool' => 'timestamp-converter',
                'body' => 'Timestamp Converter turns Unix seconds or milliseconds into a readable date in the timezone you choose, and back again for logs and API payloads.',
            ],
            [
                'title' => 'Schedule across timezones',
                'tool' => 'timezone-converter',
                'body' => 'Timezone Converter shows the same instant in several cities, which is the quickest way to avoid booking a call an hour early during a daylight-saving transition.',
            ],
            [
                'title' => 'Time a task or a focus block',
                'tool' => 'pomodoro-timer',
                'body' => 'Stopwatch records laps without leaving the tab, and Pomodoro Timer runs alternating twenty-five minute work and five minute break intervals. Use one for a timed test or workout, the other to keep a writing session on schedule.',
            ],
        ],
        'faqs' => [
            [
                'question' => 'How is age calculated?',
                'answer' => 'The calculator compares calendar dates rather than dividing by 365, so leap years are handled and the result depends correctly on whether the birthday has already passed this year.',
            ],
            [
                'question' => 'Does the timezone converter handle daylight saving?',
                'answer' => 'Yes. It uses the IANA timezone database through the browser Intl API, so offsets follow the rules in force on the chosen date instead of a fixed offset.',
            ],
            [
                'question' => 'Why does my Unix timestamp look wrong?',
                'answer' => 'Unix timestamps are always UTC, but they come in seconds and milliseconds. A value off by a factor of a thousand is usually milliseconds passed to something expecting seconds.',
            ],
        ],
    ],
];
