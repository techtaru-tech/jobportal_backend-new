<?php

/*
|--------------------------------------------------------------------------
| Job posts
|--------------------------------------------------------------------------
|
| The plan itself (free posts, price, days, how long a job stays live) is
| managed in Admin → Plans & pricing — see App\Services\PlanSettings and
| App\Services\JobPlanCatalog. The Basic / Silver / Gold per-posting packs
| are retired.
|
*/

return [

    /*
    | A job an admin approves without the company's business document stays
    | live this many days for the employer to upload it. After that it is
    | hidden from candidates until the document arrives (it comes back the
    | moment it is uploaded). See 2026_11_03_000001.
    */
    'document_grace_days' => (int) env('DOCUMENT_GRACE_DAYS', 15),

    /*
    | Off (the default): every posting, paid or free, waits for an admin to
    | approve it — the client wants each post checked before it goes live.
    | JOB_AUTO_APPROVE=true brings back "paid + verified company = live at
    | once". The free job post always goes through review.
    */
    'auto_approve_verified_paid' => (bool) env('JOB_AUTO_APPROVE', false),
];
