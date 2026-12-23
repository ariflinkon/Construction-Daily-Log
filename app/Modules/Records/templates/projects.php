<?php

/*
 * A first plan for four usual kinds of work: parts, then activities as [part, name bn, name en, days, waits for], then milestones as
 * [name bn, name en, after which activity]. The days are only a start, and the person changes them on the schedule page.
 */
return [
    'building' => ['label' => ['ভবন', 'Building'], 'phases' => [['ভিত্তি', 'Foundation', 'part'], ['নিচতলা', 'Ground floor', 'floor'], ['১ম তলা', '1st floor', 'floor'], ['২য় তলা', '2nd floor', 'floor'], ['৩য় তলা', '3rd floor', 'floor'], ['ছাদ', 'Roof', 'floor']],
        'activities' => [
            [0, 'সাইট প্রস্তুতি ও লেআউট', 'Site preparation and layout', 7, []], [0, 'মাটি কাটা', 'Excavation', 10, [0]], [0, 'পাইলিং বা ফুটিং', 'Piling or footing', 30, [1]], [0, 'গ্রেড বিম', 'Grade beam', 14, [2]],
            [1, 'নিচতলার কলাম', 'Ground floor columns', 10, [3]], [2, '১ম তলার ছাদ ঢালাই', '1st floor slab', 18, [4]], [2, '১ম তলার কলাম', '1st floor columns', 10, [5]], [3, '২য় তলার ছাদ ঢালাই', '2nd floor slab', 18, [6]],
            [3, '২য় তলার কলাম', '2nd floor columns', 10, [7]], [4, '৩য় তলার ছাদ ঢালাই', '3rd floor slab', 18, [8]], [4, '৩য় তলার কলাম', '3rd floor columns', 10, [9]], [5, 'ছাদ ঢালাই', 'Roof slab', 18, [10]],
            [1, 'ইটের গাঁথুনি', 'Brickwork', 45, [7]], [1, 'বিদ্যুৎ ও প্লাম্বিংয়ের পাইপ', 'Electrical and plumbing pipes', 30, [12]], [1, 'প্লাস্টার', 'Plaster', 45, [13]], [1, 'টাইলস', 'Tiles', 35, [14]], [1, 'দরজা ও জানালা', 'Doors and windows', 25, [14]], [1, 'রং', 'Painting', 30, [15, 16]], [1, 'ফিটিংস ও পরিষ্কার', 'Fittings and cleaning', 15, [17]],
        ], 'milestones' => [['ভিত্তি শেষ', 'Foundation complete', 3], ['কাঠামো শেষ', 'Structure complete', 11], ['হস্তান্তর', 'Handover', 18]]],
    'road' => ['label' => ['রাস্তা', 'Road'], 'phases' => [['চেইনেজ ০+০০০ থেকে ০+৫০০', 'Chainage 0+000 to 0+500', 'chainage'], ['চেইনেজ ০+৫০০ থেকে ১+০০০', 'Chainage 0+500 to 1+000', 'chainage']],
        'activities' => [
            [null, 'সার্ভে ও লেভেল', 'Survey and levels', 7, []], [0, 'মাটির কাজ ও বক্স কাটিং', 'Earthwork and box cutting', 20, [0]], [0, 'সাব-গ্রেড', 'Subgrade', 12, [1]], [0, 'বালুর স্তর (ISG)', 'Improved subgrade', 10, [2]], [0, 'সাব-বেস', 'Sub-base', 12, [3]], [0, 'বেস (WBM)', 'Base (WBM)', 14, [4]],
            [1, 'মাটির কাজ ও বক্স কাটিং', 'Earthwork and box cutting', 20, [1]], [1, 'সাব-গ্রেড ও সাব-বেস', 'Subgrade and sub-base', 24, [6]], [1, 'বেস (WBM)', 'Base (WBM)', 14, [7]], [null, 'প্রাইম কোট ও কার্পেটিং', 'Prime coat and carpeting', 12, [5, 8]], [null, 'সিল কোট', 'Seal coat', 6, [9]], [null, 'শোল্ডার ও রোড মার্কিং', 'Shoulder and road marking', 8, [10]],
        ], 'milestones' => [['বেস শেষ', 'Base complete', 8], ['কার্পেটিং শেষ', 'Carpeting complete', 9], ['হস্তান্তর', 'Handover', 11]]],
    'drain' => ['label' => ['ড্রেন', 'Drain'], 'phases' => [['১ম অংশ', 'Part 1', 'chainage'], ['২য় অংশ', 'Part 2', 'chainage']],
        'activities' => [
            [null, 'সার্ভে ও লেআউট', 'Survey and layout', 5, []], [0, 'মাটি কাটা ও শোরিং', 'Excavation and shoring', 12, [0]], [0, 'বালু ও ব্রিক সলিং', 'Sand and brick soling', 6, [1]], [0, 'তলার ঢালাই', 'Bottom slab', 8, [2]], [0, 'দেয়াল ঢালাই', 'Side walls', 12, [3]],
            [1, 'মাটি কাটা ও শোরিং', 'Excavation and shoring', 12, [1]], [1, 'বালু ও ব্রিক সলিং', 'Sand and brick soling', 6, [5]], [1, 'তলার ঢালাই', 'Bottom slab', 8, [6]], [1, 'দেয়াল ঢালাই', 'Side walls', 12, [7]], [null, 'কভার স্ল্যাব তৈরি ও বসানো', 'Cover slabs', 14, [4, 8]], [null, 'মাটি ভরাট ও পরিষ্কার', 'Backfilling and cleaning', 7, [9]],
        ], 'milestones' => [['কাঠামো শেষ', 'Structure complete', 8], ['হস্তান্তর', 'Handover', 10]]],
    'bridge' => ['label' => ['সেতু বা কালভার্ট', 'Bridge or culvert'], 'phases' => [['ভিত্তি', 'Foundation', 'part'], ['অ্যাবাটমেন্ট ও পিয়ার', 'Abutments and piers', 'part'], ['ডেক', 'Deck', 'part'], ['সংযোগ সড়ক', 'Approach road', 'part']],
        'activities' => [
            [0, 'বিকল্প পথ ও সাইট প্রস্তুতি', 'Diversion and site preparation', 14, []], [0, 'পাইলিং', 'Piling', 45, [0]], [0, 'পাইল ক্যাপ', 'Pile caps', 20, [1]], [1, 'অ্যাবাটমেন্ট ও উইং ওয়াল', 'Abutments and wing walls', 35, [2]], [1, 'পিয়ার ও ক্যাপ', 'Piers and caps', 25, [2]],
            [2, 'গার্ডার', 'Girders', 40, [3, 4]], [2, 'ডেক স্ল্যাব', 'Deck slab', 25, [5]], [2, 'রেলিং ও ওয়্যারিং কোর্স', 'Railing and wearing course', 15, [6]], [3, 'সংযোগ সড়কের মাটি ভরাট', 'Approach embankment', 25, [3]], [3, 'সংযোগ সড়কের পেভমেন্ট', 'Approach pavement', 20, [8]], [3, 'প্রোটেকশন কাজ', 'Protection work', 20, [8]],
        ], 'milestones' => [['ভিত্তি শেষ', 'Foundation complete', 2], ['ডেক শেষ', 'Deck complete', 6], ['হস্তান্তর', 'Handover', 9]]],
];
