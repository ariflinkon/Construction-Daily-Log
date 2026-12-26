<?php

// What the software looks like until an administrator chooses something else on geckox.net (App\Support\Brand).
return [
    'name' => 'কনস্ট্রাকশন ম্যানেজমেন্ট', 'name_en' => 'Construction Management',
    'title' => 'কনস্ট্রাকশন সাইট ম্যানেজমেন্ট সিস্টেম', 'title_en' => 'Construction Site Management System',

    // The two colours in resources/css/app.css and public/favicon.svg, written the same way.
    'main' => '#2A4E45', 'accent' => '#D8FF85',
    'ground' => '#F4F7F1', 'ink' => '#0B0D0C', 'sunk' => '#EDF2E9',

    // The shade of the bar of a phone, and of the ground the supporting colour stands on.
    'bar' => 'deep',

    // Words are written in the supporting colour: WCAG asks 4.5.
    'accent_contrast' => 4.5,

    // Which variables of the style sheet take which shade (Brand::shades). Warning colours and charts say something and stay.
    'css' => [
        'light' => ['teal' => 'main', 'gecko' => 'mid', 'lime' => 'accent', 'note-wash' => 'wash', 'rail' => 'deep', 'mark-main' => 'main', 'mark-accent' => 'accent'],
        'dark' => ['teal' => 'night', 'on-teal' => 'deep', 'gecko' => 'night_mid', 'lime' => 'accent', 'note-wash' => 'night_wash', 'rail' => 'black', 'mark-main' => 'main', 'mark-accent' => 'accent'],
    ],

    // Main: buttons, links and the menu. Accent: the sign and what should catch the eye.
    'themes' => [
        ['name' => 'Deep green and lime', 'main' => '#2A4E45', 'accent' => '#D8FF85'],
        ['name' => 'Harbour blue', 'main' => '#1D4E7E', 'accent' => '#FFD166'],
        ['name' => 'Slate and amber', 'main' => '#36454F', 'accent' => '#FFC857'],
        ['name' => 'Brick', 'main' => '#7E3324', 'accent' => '#FFD9A0'],
        ['name' => 'Plum', 'main' => '#5B2A54', 'accent' => '#F6C9EC'],
        ['name' => 'Petrol', 'main' => '#0F5560', 'accent' => '#9BE8DC'],
        ['name' => 'Olive', 'main' => '#4A5320', 'accent' => '#E9F08A'],
        ['name' => 'Indigo', 'main' => '#3A3A8C', 'accent' => '#C9D2FF'],
    ],
];
