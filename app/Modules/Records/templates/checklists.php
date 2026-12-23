<?php

/* Points that site engineers usually look at before a stage goes on. They are a reminder, not a standard: each company changes them. */
return [
    'before_casting' => ['ঢালাইয়ের আগে', 'Before casting', [
        ['শাটারিংয়ের মাপ, লেভেল ও সোজা হওয়া দেখা হয়েছে', 'Size, level and line of the formwork checked'], ['শাটারের ঠেকনা ও জোড়া শক্ত', 'Props and joints of the formwork are tight'], ['রডের ব্যাস, সংখ্যা ও দূরত্ব ড্রয়িং অনুযায়ী', 'Bar size, number and spacing follow the drawing'],
        ['ল্যাপিং ও হুক ড্রয়িং অনুযায়ী', 'Laps and hooks follow the drawing'], ['কভার ব্লক দেওয়া হয়েছে', 'Cover blocks are in place'], ['বিদ্যুৎ ও প্লাম্বিংয়ের পাইপ বসানো হয়েছে', 'Electrical and plumbing pipes are in place'], ['ভেতর পরিষ্কার ও ভেজানো', 'The inside is clean and wet'], ['ভাইব্রেটর ও মিক্সার প্রস্তুত', 'Vibrator and mixer are ready'],
    ]],
    'rebar' => ['রড বাঁধাই', 'Rebar work', [
        ['রডের গ্রেড ও ব্যাস মেলানো হয়েছে', 'Grade and size of the bars checked'], ['রডে মরিচা, তেল বা কাদা নেই', 'Bars are free of loose rust, oil and mud'], ['মূল রডের সংখ্যা ঠিক', 'Number of main bars is right'], ['রিং বা স্টিরাপের দূরত্ব ঠিক', 'Spacing of ties or stirrups is right'], ['ল্যাপিংয়ের দৈর্ঘ্য ও স্থান ঠিক', 'Length and place of the laps are right'], ['বাঁধাই শক্ত', 'Binding is tight'], ['কভার ঠিক', 'Cover is right'],
    ]],
    'brickwork' => ['ইটের গাঁথুনি', 'Brickwork', [
        ['ইট ভেজানো হয়েছে', 'Bricks were soaked'], ['মশলার অনুপাত ঠিক', 'Mortar mix is right'], ['দেয়াল সোজা ও লেভেলে', 'Wall is plumb and level'], ['জোড়ার পুরুত্ব সমান', 'Joints are even'], ['দরজা-জানালার মাপ ঠিক', 'Door and window openings are right'], ['কিউরিং চলছে', 'Curing is going on'],
    ]],
    'plaster' => ['প্লাস্টার', 'Plaster', [
        ['দেয়াল পরিষ্কার ও ভেজানো', 'Wall is clean and wet'], ['কনসিল পাইপের কাজ শেষ', 'Concealed pipes are finished'], ['পুরুত্ব ঠিক', 'Thickness is right'], ['কোনা ও তল সোজা', 'Corners and faces are straight'], ['ফাঁপা শব্দ নেই', 'No hollow sound'], ['কিউরিং চলছে', 'Curing is going on'],
    ]],
    'pile' => ['পাইলের কাজ', 'Piling', [
        ['পাইলের অবস্থান মাপা হয়েছে', 'Position of the pile measured'], ['গভীরতা মাপা হয়েছে', 'Depth measured'], ['খাঁচা ড্রয়িং অনুযায়ী', 'Cage follows the drawing'], ['তলা পরিষ্কার করা হয়েছে', 'Bottom was cleaned'], ['ঢালাই একটানা হয়েছে', 'Concrete was poured without a break'], ['সিলিন্ডার নেওয়া হয়েছে', 'Cylinders were taken'],
    ]],
    'road' => ['রাস্তার স্তর', 'Road layers', [
        ['লেভেল ও ঢাল মাপা হয়েছে', 'Level and slope measured'], ['মাল পরীক্ষার ফল আছে', 'Test results of the material are at hand'], ['স্তরের পুরুত্ব ঠিক', 'Thickness of the layer is right'], ['রোলিং করা হয়েছে', 'Layer was rolled'], ['কমপ্যাকশন পরীক্ষা হয়েছে', 'Compaction was tested'], ['কিনারা ঠিক', 'Edges are right'],
    ]],
    'scaffold' => ['মাচা ও উঁচু জায়গার কাজ', 'Scaffolding and work at height', [
        ['মাচার খুঁটি শক্ত মাটিতে', 'Legs stand on firm ground'], ['আড়াআড়ি বাঁধন আছে', 'Cross bracing is in place'], ['হাঁটার পাটাতন পুরো ও শক্ত', 'Platforms are complete and firm'], ['রেলিং আছে', 'Guard rails are in place'], ['কর্মীদের হেলমেট ও বেল্ট আছে', 'Workers have helmets and belts'], ['নিচে চলাচল বন্ধ', 'Nobody passes below'],
    ]],
    'site_safety' => ['সাইটের দৈনিক নিরাপত্তা', 'Daily site safety', [
        ['কর্মীদের হেলমেট, জুতা ও দস্তানা আছে', 'Workers have helmets, shoes and gloves'], ['খোলা গর্ত ঘেরা', 'Open pits are fenced'], ['বিদ্যুতের তার ও সুইচ ঢাকা', 'Electric wires and switches are covered'], ['প্রাথমিক চিকিৎসার বাক্স আছে', 'First aid box is at hand'], ['আগুন নেভানোর ব্যবস্থা আছে', 'Fire extinguisher is at hand'], ['পানি ও টয়লেট আছে', 'Water and toilet are there'],
    ]],
];
