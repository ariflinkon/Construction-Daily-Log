<?php

return [
    'code_taken' => 'Another project already has this code.',
    'date_future' => 'The date is in the future.',
    'too_many_rows' => 'This section is full.',
    'period_too_long' => 'A weekly report covers up to 7 days and a monthly one up to 31 days.',
    'page_expired' => 'The page was open too long. Repeat the last step.',
    'invite_subject' => ':company invites you to GeckoX Site Log',
    'invite_body' => ":company invites you to its daily site logs.\n\nOpen this link and sign in with this email address:\n:link\n\nThe link works for 7 days. If you do not know this company, ignore this mail.",
    'sign_in_expired' => 'The sign-in took too long or was used already. Start again.',
    'sign_in_failed' => 'geckox.net did not answer, so the sign-in could not finish. Try again in a few minutes.',
    // The first setup, shown by geckox.net.
    'setup' => [
        'company' => 'Company name',
        'project' => 'Name of your first project',
        'project_hint' => 'For example: Green House Building, Mirpur',
        'language' => 'Report language',
        'bn' => 'Bangla',
        'en' => 'English',
    ],
    'report_subject_daily' => 'Daily site report: :project, :date',
    'report_subject_weekly' => 'Weekly site report: :project, :date',
    'report_subject_monthly' => 'Monthly site report: :project, :date',
    'report_body' => "Project: :project\nDate: :date\n\nThe report is attached.\n\n:company",
    'alerts_subject' => 'To remember today: :company',
];
