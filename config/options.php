<?php

/*
|--------------------------------------------------------------------------
| Reference / configuration data (API_REQUIREMENTS.md §10)
|--------------------------------------------------------------------------
|
| These lists mirror the hardcoded MockDataProvider lists in the Flutter app.
| They are served verbatim by GET /api/v1/config/options so the app can switch
| off its local constants without any other change. Seed lists are open (a
| recruiter may type freeform qualifications — see §8.1); the closed
| enums live in app/Enums instead.
|
*/

return [

    // §10.1 Job categories ("Browse by role")
    'categories' => [
        'Nurse',
        'Doctor',
        'Pharmacist',
        'Lab Technician',
        'Radiology Technician',
        'Physiotherapist',
        'Dietitian',
        'Medical Officer',
    ],

    // §10.2 Experience bands
    'experience_bands' => [
        'Fresher',
        '0–1 yr',
        '1–3 yrs',
        '3–5 yrs',
        '5–10 yrs',
        '10+ yrs',
    ],

    // §10.3 Qualifications (seed list — not a closed enum)
    'qualifications' => [
        'B.Sc Nursing',
        'GNM',
        'ANM',
        'MBBS',
        'BDS',
        'BAMS',
        'BHMS',
        'B.Pharm',
        'D.Pharm',
        'M.Pharm',
        'BPT',
        'MPT',
        'B.Sc MLT',
        'DMLT',
        'M.Sc Nursing',
    ],

    // §10.5 Job types
    'job_types' => [
        'Full Time',
        'Part Time',
        'Contract',
        'Internship',
    ],

    // §10.6 Shifts
    'shifts' => [
        'Day',
        'Night',
        'Rotational',
        'Flexible',
    ],

    // §10.7 Cities — Rajasthan-first for launch, extensible to any Indian city.
    // Not validated as a closed list anywhere; this is picker seed data only.
    // Alphabetical — this is the list the city filter's chips are drawn from,
    // and the client asked for the filter itself to read that way.
    'cities' => [
        'Ajmer',
        'Alwar',
        'Bharatpur',
        'Bikaner',
        'Jaipur',
        'Jodhpur',
        'Kota',
        'Udaipur',
    ],

    // §10.9 Languages + proficiency levels
    'languages' => [
        'Hindi',
        'English',
        'Rajasthani',
        'Punjabi',
        'Gujarati',
        'Marwari',
    ],

    // What a candidate can do in the language, not a self-rated proficiency.
    //
    // Read straight off the enum rather than written out again. These were
    // two lists that had to be kept equal by hand, and they came apart: the
    // enum moved to read/write/speak while this list still said
    // Basic/Intermediate/Fluent/Native, so `/config/options` offered the app
    // four values that validation then refused.
    'language_levels' => App\Enums\LanguageLevel::values(),

    // How well, as opposed to `language_levels`' what — the client's table
    // asks for both. Closed: validated with Rule::in().
    'language_proficiencies' => [
        'Native',
        'Professional',
        'Conversational',
    ],

    // §1.8 `organisation_industry` (§7.2)
    'organisation_industries' => [
        'Hospital',
        'Clinic',
        'Diagnostic Lab',
        'Pharmacy',
        'Nursing Home',
        'Home Healthcare',
        'Medical College',
        'Staffing Agency',
        'Other',
    ],

    // §1.8 `organisation_size` (§7.2)
    'organisation_sizes' => [
        'Small',
        'Mid',
        'Large',
    ],

    // §10.10 Salary steps (Post Job salary picker)
    'salary_steps' => [
        '10K',
        '15K',
        '20K',
        '25K',
        '30K',
        '35K',
        '40K',
        '50K',
        '60K',
        '75K',
        '1L',
    ],

    /*
    | Salary filter chips (browse filter sheet)
    |
    | Deliberately separate from `salary_steps`: those are Post-a-Job picker
    | values and include '1L', which the client parses for a filter threshold
    | by pulling the leading digits — '1L' would read as ₹1,000. These are the
    | only values safe to filter on.
    */
    'salary_filters' => [
        '₹10K+',
        '₹20K+',
        '₹30K+',
        '₹50K+',
        '₹75K+',
    ],

    /*
    | The subject an education entry is in.
    |
    | A suggestion shortlist, never a whitelist: the field accepts freeform, so
    | a subject nobody listed here is still enterable. This used to be the
    | profile-level Smart Apply field as well; that one is gone, and a job can
    | no longer demand a specialization.
    |
    | Grouped by discipline, and the groups follow `qualifications` above —
    | there is a degree in this list for every one in that one. A nursing
    | shortlist alone would have left a B.Pharm or a DMLT holder typing their
    | own subject every time, which is the picker admitting it does not know
    | who is filling it in.
    |
    | Ordered with the general clinical subjects first because they are the
    | ones most candidates pick; the sheet has search, so length past the first
    | screenful costs nothing.
    |
    | British spellings throughout — Paediatrics, Orthopaedics, Haematology —
    | matching the rest of the app's copy.
    */
    'specializations' => [
        // General clinical — nursing (B.Sc/M.Sc Nursing, GNM, ANM) and
        // medicine (MBBS) both draw from here.
        'Critical Care',
        'Emergency',
        'Intensive Care',
        'General Medicine',
        'General Surgery',
        'Paediatrics',
        'Neonatal Care',
        'Cardiology',
        'Cardiac Care',
        'Oncology',
        'Orthopaedics',
        'Neurology',
        'Obstetrics & Gynaecology',
        'Operation Theatre',
        'Anaesthesia',
        'Dialysis',
        'Nephrology',
        'Gastroenterology',
        'Pulmonology',
        'Endocrinology',
        'Urology',
        'Dermatology',
        'ENT',
        'Ophthalmology',
        'Psychiatry',
        'Mental Health',
        'Geriatrics',
        'Community Health',
        'Infection Control',
        'Wound Care',
        'Palliative Care',

        // Medical imaging — Radiology Technician.
        'Radiology',
        'X-Ray',
        'CT Scan',
        'MRI',
        'Ultrasound',
        'Mammography',
        'Nuclear Medicine',
        'Interventional Radiology',
        'Radiotherapy',

        // Laboratory — B.Sc MLT, DMLT.
        'Medical Laboratory Technology',
        'Biochemistry',
        'Microbiology',
        'Pathology',
        'Histopathology',
        'Haematology',
        'Cytology',
        'Serology',
        'Blood Banking',
        'Transfusion Medicine',
        'Molecular Biology',

        // Pharmacy — B.Pharm, D.Pharm, M.Pharm.
        'Clinical Pharmacy',
        'Hospital Pharmacy',
        'Pharmaceutics',
        'Pharmacology',
        'Pharmaceutical Chemistry',
        'Pharmacognosy',
        'Pharmaceutical Quality Assurance',
        'Pharmacovigilance',

        // Physiotherapy — BPT, MPT.
        'Orthopaedic Physiotherapy',
        'Neurological Physiotherapy',
        'Cardiopulmonary Physiotherapy',
        'Sports Physiotherapy',
        'Paediatric Physiotherapy',
        'Rehabilitation',

        // Nutrition and dietetics — Dietitian.
        'Clinical Nutrition',
        'Dietetics',
        'Public Health Nutrition',
        'Sports Nutrition',
        'Food Science',

        // Dental — BDS.
        'Oral Medicine',
        'Oral & Maxillofacial Surgery',
        'Orthodontics',
        'Periodontics',
        'Prosthodontics',
        'Conservative Dentistry',
        'Paedodontics',

        // AYUSH — BAMS, BHMS.
        'Ayurveda',
        'Panchakarma',
        'Homoeopathy',
        'Yoga & Naturopathy',
        'Unani',

        // Allied health and hospital operations.
        'Operation Theatre Technology',
        'Anaesthesia Technology',
        'Dialysis Technology',
        'Perfusion Technology',
        'Respiratory Therapy',
        'Emergency Medical Services',
        'Optometry',
        'Audiology & Speech Therapy',
        'Occupational Therapy',
        'Hospital Administration',
        'Public Health',
        'Medical Records',
        'Health Informatics',
    ],

    /*
    | Designation suggestions for the candidate's work-experience form.
    | A suggestion shortlist, never a whitelist — the field accepts freeform.
    */
    'designations' => [
        'Staff Nurse',
        'Senior Staff Nurse',
        'ICU Nurse',
        'Nursing Supervisor',
        'Head Nurse',
        'Duty Doctor',
        'Medical Officer',
        'Resident Doctor',
        'Pharmacist',
        'Chief Pharmacist',
        'Lab Technician',
        'Senior Lab Technician',
        'Radiology Technician',
        'Physiotherapist',
        'Dietitian',
        'OT Technician',
    ],

    /*
    | Employer / institute suggestions, shared by the work-experience
    | ("organization") and education ("institute") forms. Freeform is accepted;
    | this only saves typing for the common cases.
    */
    'institutes' => [
        'Fortis Hospital',
        'Fortis Escorts',
        'Apollo Hospitals',
        'SMS Hospital',
        'AIIMS Jodhpur',
        'Narayana Hospital',
        'Manipal Hospital',
        'Metro Diagnostics',
        'Rajasthan University of Health Sciences',
        'MedPlus',
    ],

    /*
    | Hospital departments, for the candidate's work-experience form.
    | A suggestion shortlist like 'designations' — freeform is accepted.
    |
    | Served from here rather than from the app so a new department is a config
    | change, not an app release.
    */
    'departments' => [
        'ICU',
        'Emergency',
        'OPD',
        'OT',
        'Ward',
        'Pharmacy',
        'Lab',
        'Radiology',
        'Administration',
    ],

    /*
    | Genders offered on the candidate's personal-information form.
    |
    | Unlike most lists here this one IS closed — CandidateProfileController
    | validates `dob`'s sibling `gender` with Rule::in(). Keep the two in step:
    | anything added here has to be added to that rule, or the app will offer a
    | value the API then rejects.
    */
    'genders' => [
        'Male',
        'Female',
        'Other',
    ],

    /*
    |--------------------------------------------------------------------------
    | Post a Job — the selection lists behind steps 1–3
    |--------------------------------------------------------------------------
    |
    | All closed (validated with Rule::in) and all picked, never typed: the
    | client's rule for the employer flow is that only a name, a mobile
    | number and an email are ever keyed in.
    */

    // Step 2 · the lowest level of schooling the job will consider.
    'education_levels' => [
        '10th',
        '10+2',
        'Diploma / ITI',
        'Graduate',
        'Post Graduate',
    ],

    // Step 2 · who the employer would prefer — "Any" is a real answer.
    'gender_preferences' => [
        'Male',
        'Female',
        'Any',
    ],

    // Step 2 · how candidates reach the employer: id => label.
    'contact_modes' => [
        'calls' => 'Calls only',
        'calls_whatsapp' => 'Calls & WhatsApp',
        'apply_only' => 'Apply only',
    ],

    // Step 3 · who the employer is hiring for: id => [label, explanation].
    'hiring_types' => [
        'company' => ['label' => 'Company', 'description' => 'I hire for my own company / store'],
        'consultancy' => ['label' => 'Consultancy / Manpower firm', 'description' => 'I hire for third-party companies'],
    ],

    /*
    | Marital status, offered on the candidate's personal-information form.
    | Closed — validated with Rule::in(), same as `genders` above.
    */
    'marital_statuses' => [
        'Single',
        'Married',
        'Divorced',
        'Widowed',
    ],

    /*
    | Indian states + union territories, for "Current state" — closed, unlike
    | `cities` (a Rajasthan-first seed list a candidate can still type past).
    | A candidate can be based anywhere, so this list is national rather than
    | scoped to where the app currently posts jobs.
    */
    'states' => array_keys(require __DIR__.'/india_locations.php'),

    /*
    | State -> its cities (districts plus well-known cities), for the
    | dependent Current state -> Current city pickers. See india_locations.php.
    */
    'state_cities' => require __DIR__.'/india_locations.php',

    /*
    | Suggested professional skills for the candidate's profile — a shortlist
    | the picker offers, not a whitelist: a candidate can add their own.
    */
    'professional_skills' => [
        'Communication',
        'Team Management',
        'Customer Handling',
        'Problem Solving',
        'Leadership',
        'Training',
        'Documentation',
        'Inventory Management',
    ],

    /*
    | Suggested hobbies / interests — capped at three (see
    | CandidateProfileController::updateAbout). A shortlist, not a whitelist;
    | the candidate can add their own. Genuine interests only — a resume is
    | not the place for anything that reads as a joke.
    */
    'hobby_interests' => [
        'Reading',
        'Fitness',
        'Sports',
        'Travelling',
        'Volunteering',
        'Photography',
        'Technology',
        'Gardening',
        'Gaming',
    ],

    /*
    | Notice period, offered on the candidate's availability form. A
    | shortlist, not a closed enum — Rule::in isn't applied so an employer's
    | unusual contractual notice is never rejected outright.
    */
    'notice_periods' => [
        'Immediate',
        '15 Days',
        '1 Month',
        '2 Months',
        '3 Months',
    ],

    /*
    | How an education was pursued. Closed — validated the same way as
    | `genders`.
    */
    'education_types' => [
        'Full-time',
        'Part-time',
        'Distance',
    ],

    /*
    | How far the education year pickers reach.
    |
    | Rendered into a concrete list of years by ConfigController from the
    | server's clock, so it never goes stale the way a literal list of years
    | would every January. 'ahead' covers students graduating this session.
    */
    'passing_years' => [
        'ahead' => 1,
        'back' => 50,
    ],

    /*
    |--------------------------------------------------------------------------
    | Job filter groups (§4.1)
    |--------------------------------------------------------------------------
    |
    | The filter sheet in the app is drawn from this, not from anything in the
    | app bundle. Each group names the option list its values come from, so an
    | admin adding a city or an experience band through the option-list screens
    | shows up as a filter chip on the next cold start — no app release.
    |
    | `/jobs` builds its own whitelist from the same declaration, so a group
    | added here filters correctly the moment it is served: the app sends
    | whatever `param` says and the API reads exactly the params it declared.
    | Anything not declared here is ignored by both sides.
    |
    |   key    — stable identifier; what the app keys its selection by
    |   label  — the group heading in the sheet
    |   param  — the `/jobs` query parameter the app sends
    |   list   — the option list the chips come from
    |   column — the `job_postings` column matched
    |   type   — `in` (any of the picked values) or `min` (lowest ₹ threshold)
    |
    */
    // City first, per the client's own spec — an "Organisation" group after
    // it is asked for too, but nothing in this app can populate one yet:
    // there is no bounded list of employer names the way there is for every
    // other group here (`organisation` is free text an employer types on
    // their own job, not picked from a catalogue). Reference designs for the
    // filter sheet were promised and never arrived; adding a group with no
    // real data behind it would be guessing at both once.
    'job_filters' => [
        [
            'key' => 'city',
            'label' => 'City',
            'param' => 'city',
            'list' => 'cities',
            'column' => 'city',
            'type' => 'in',
        ],
        [
            'key' => 'experience',
            'label' => 'Experience',
            'param' => 'experience',
            'list' => 'experience_bands',
            'column' => 'experience',
            'type' => 'in',
        ],
        [
            'key' => 'salary',
            'label' => 'Salary',
            'param' => 'min_salary',
            // `salary_filters`, not `salary_steps` — the latter's "1L" parses
            // to a ₹1,000 threshold.
            'list' => 'salary_filters',
            'column' => 'salary_min',
            'type' => 'min',
        ],
        [
            'key' => 'job_type',
            'label' => 'Job type',
            'param' => 'job_type',
            'list' => 'job_types',
            'column' => 'type',
            'type' => 'in',
        ],
        [
            'key' => 'shift',
            'label' => 'Shift',
            'param' => 'shift',
            'list' => 'shifts',
            'column' => 'shift',
            'type' => 'in',
        ],
    ],

    /*
    | Approximate city-centre coordinates.
    |
    | Distance-based recommendation reads a job's own latitude/longitude when it
    | has them, which only happens when the recruiter posted through the map
    | picker. This is the fallback for every manually-entered location, so a job
    | still participates in "near me" sorting instead of dropping out of it.
    */
    'city_coordinates' => [
        'Jaipur' => ['lat' => 26.9124, 'lng' => 75.7873],
        'Jodhpur' => ['lat' => 26.2389, 'lng' => 73.0243],
        'Udaipur' => ['lat' => 24.5854, 'lng' => 73.7125],
        'Kota' => ['lat' => 25.2138, 'lng' => 75.8648],
        'Ajmer' => ['lat' => 26.4499, 'lng' => 74.6399],
        'Bikaner' => ['lat' => 28.0229, 'lng' => 73.3119],
        'Alwar' => ['lat' => 27.5530, 'lng' => 76.6346],
        'Bharatpur' => ['lat' => 27.2152, 'lng' => 77.5030],
        'Delhi' => ['lat' => 28.7041, 'lng' => 77.1025],
        'Ahmedabad' => ['lat' => 23.0225, 'lng' => 72.5714],
        'Mumbai' => ['lat' => 19.0760, 'lng' => 72.8777],
        'Pune' => ['lat' => 18.5204, 'lng' => 73.8567],
    ],

    // §4.4 Curated typeahead synonyms, merged with live job titles.
    'search_dictionary' => [
        'Staff Nurse',
        'ICU Nurse',
        'Nurse',
        'Head Nurse',
        'Doctor',
        'Medical Officer',
        'Duty Doctor',
        'Pharmacist',
        'Lab Technician',
        'Radiology Technician',
        'Physiotherapist',
        'Dietitian',
        'OT Technician',
        'Emergency Nurse',
    ],

    /*
    |--------------------------------------------------------------------------
    | Upload limits (§3.11, §3.12, §3.13, §7.3)
    |--------------------------------------------------------------------------
    */
    'uploads' => [
        'photo' => [
            'max_kb' => 3 * 1024,
            'mimes' => ['jpg', 'jpeg', 'png'],
        ],
        'intro_video' => [
            'max_kb' => 50 * 1024,
            'max_seconds' => 60,
            'mimes' => ['mp4', 'mov', 'quicktime'],
        ],
        'organisation_logo' => [
            'max_kb' => 3 * 1024,
            'mimes' => ['jpg', 'jpeg', 'png'],
        ],
        'organisation_document' => [
            'max_kb' => 10 * 1024,
            'mimes' => ['pdf', 'jpg', 'jpeg', 'png'],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | OTP (§2.1)
    |--------------------------------------------------------------------------
    */
    'otp' => [
        'length' => 6,
        'ttl_minutes' => 10,
        'max_attempts' => (int) env('OTP_MAX_ATTEMPTS', 5),
        // Rate limit: 3 sends per phone per 10 minutes. Overridable so local
        // dev can raise the cap while re-testing a login flow — production
        // keeps the §2.1 default by simply not setting the env vars.
        'max_sends' => (int) env('OTP_MAX_SENDS', 3),
        'send_window_minutes' => (int) env('OTP_SEND_WINDOW_MINUTES', 10),
        // A code verify also accepts, and the code echoed in the API reply —
        // for local testing only. Both are ignored outright in production
        // (APP_ENV=production), whatever .env says: a master code there let
        // anyone sign in to any account.
        'debug_code' => in_array(env('APP_ENV'), ['local', 'testing'], true) ? env('OTP_DEBUG_CODE') : null,
        'expose_code_in_response' => in_array(env('APP_ENV'), ['local', 'testing'], true) && (bool) env('OTP_EXPOSE_CODE', false),
        // App Store / Play Store review login. This one number signs in with
        // this fixed code, in production too: no SMS goes out and the send
        // limit does not apply, so a reviewer is never stuck waiting for a
        // text. It opens only this number's own accounts (job seeker and
        // employer) — unlike debug_code, never anyone else's. Set
        // OTP_REVIEW_PHONE= (empty) to switch it off.
        'review_phone' => (string) env('OTP_REVIEW_PHONE', '9999999999'),
        'review_code' => (string) env('OTP_REVIEW_CODE', '123456'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Tokens (§1.2) — a sign-in on the app or the website lasts a year, so
    | nobody is sent back to the OTP screen every month. Signing out (or
    | deleting the account) still ends it at once.
    |--------------------------------------------------------------------------
    */
    'token_ttl_days' => (int) env('TOKEN_TTL_DAYS', 365),

    'pagination' => [
        'per_page' => 20,
        'max_per_page' => 100,
    ],
];
