<?php
/**
 * includes/ipophl_forms.php
 * -----------------------------------------------------------------
 * Single source of truth for official IPOPHL physical filing forms
 * integrated into ZPPSU-IPO (v6.0):
 *   1. Copyright         — BCRR FORM 2025-1 (Pages 1–3) + BCRR FORM 2025-2
 *   2. Utility Model     — Request for Registration of a Utility Model
 *                          (Rev. 01, March 2015 — Sheets 1–2 + Supplemental Box)
 *   3. Industrial Design — IPOPHL Form 300 (Pages 1–2)
 *
 * Provides canonical option catalogs, server-side sanitizers, strict
 * conditional validators, readable plain-text disclosure compilers
 * (backward compatibility), and versioned JSON payload builders.
 * -----------------------------------------------------------------
 */

if (!function_exists('ipophl_copyright_classes')) {

    /**
     * Official 18 Copyright Classifications (A–R) from BCRR FORM 2025-1 Page 3 of 3.
     * Each entry carries acceptable authorship claims and deposit format guidance.
     */
    function ipophl_copyright_classes(): array
    {
        return [
            'A' => [
                'code'              => 'A',
                'label'             => 'Class A — Books, pamphlets, articles and other writings',
                'short'             => 'Books, pamphlets, articles, theses & other writings',
                'note'              => 'Includes masteral theses and doctoral dissertations.',
                'acceptable_claims' => ['Text', 'Artwork (2 or 3 Dimensional)', 'Selection, arrangement, coordination of the work\'s elements'],
                'deposit_format'    => 'Electronic copy of the work in PDF format (portal enforces .pdf).',
            ],
            'B' => [
                'code'              => 'B',
                'label'             => 'Class B — Periodicals and newspapers',
                'short'             => 'Periodicals, e-journals, newspapers & magazines',
                'note'              => 'Includes electronic journals, newspapers, and magazines.',
                'acceptable_claims' => ['Text', 'Artwork (2 or 3 Dimensional)', 'Selection, arrangement, coordination of the work\'s elements'],
                'deposit_format'    => 'Electronic copy of the periodical/issue in PDF format.',
            ],
            'C' => [
                'code'              => 'C',
                'label'             => 'Class C — Lectures, sermons, addresses, dissertations prepared for oral delivery',
                'short'             => 'Oral lectures, sermons, addresses & speeches',
                'note'              => 'Includes speeches prepared for delivery. Note: for masteral theses & doctoral dissertations, use Class A.',
                'acceptable_claims' => ['Text', 'Artwork (2 or 3 Dimensional)', 'Selection, arrangement, coordination of the work\'s elements'],
                'deposit_format'    => 'Written manuscript or transcript in PDF format.',
            ],
            'D' => [
                'code'              => 'D',
                'label'             => 'Class D — Letters',
                'short'             => 'Letters, circulars, encyclicals & emails',
                'note'              => 'Includes circulars, encyclicals, electronic messages or emails, etc.',
                'acceptable_claims' => ['Text', 'Artwork (2 or 3 Dimensional)', 'Selection, arrangement, coordination of the work\'s elements'],
                'deposit_format'    => 'Electronic copy of the letter(s) or compilation in PDF format.',
            ],
            'E' => [
                'code'              => 'E',
                'label'             => 'Class E — Dramatic or dramatico-musical compositions; choreographic works',
                'short'             => 'Dramatic scripts, operas, choreographies & stage acts',
                'note'              => 'Includes scripts for plays, operas, choreographies, pantomimes, magic routines, and other novelty acts.',
                'acceptable_claims' => ['Text', 'Script', 'Choreographic work', 'Artwork (2 or 3 Dimensional)', 'Selection, arrangement, coordination of the work\'s elements'],
                'deposit_format'    => 'Electronic copy of script/sheet notation in PDF (attach AV reference at IPO desk if applicable).',
            ],
            'F' => [
                'code'              => 'F',
                'label'             => 'Class F — Musical compositions, with or without words',
                'short'             => 'Musical compositions & songs (with or without lyrics)',
                'note'              => 'Covers original music and/or derivative musical arrangements.',
                'acceptable_claims' => ['Musical Composition', 'Lyrics', 'Musical arrangement (For derivative work)'],
                'deposit_format'    => 'Music sheet/score, tab/notation & lyrics compiled in PDF (MP3/WAV media submitted to IPO desk as needed).',
            ],
            'G' => [
                'code'              => 'G',
                'label'             => 'Class G — Works of drawing, painting, architecture, sculpture, engraving, lithography or art',
                'short'             => 'Fine art, paintings, architecture, sculpture & digital art',
                'note'              => 'Includes models or designs for works of art and digital artworks.',
                'acceptable_claims' => ['Artwork (2 or 3 Dimensional)', 'Architectural work', 'Drawings', 'Text', 'Selection, arrangement, coordination of the work\'s elements'],
                'deposit_format'    => 'High-resolution copy compiled in PDF; for 3D works, include photos of all sides.',
            ],
            'H' => [
                'code'              => 'H',
                'label'             => 'Class H — Original ornamental designs or models for articles of manufacture',
                'short'             => 'Ornamental designs & works of applied art',
                'note'              => 'Whether or not registrable as an industrial design, and other works of applied art.',
                'acceptable_claims' => ['Artwork (2 or 3 Dimensional)'],
                'deposit_format'    => 'Clear illustrations/photos compiled in PDF; for 3D objects, include photos of all sides.',
            ],
            'I' => [
                'code'              => 'I',
                'label'             => 'Class I — Illustrations, maps, plans, sketches, charts & 3D works (geography/architecture/science)',
                'short'             => 'Maps, plans, architectural blueprints, charts & sketches',
                'note'              => 'Relative to geography, topography, architecture, or science.',
                'acceptable_claims' => ['Artwork (2 or 3 Dimensional)', 'Architectural work', 'Drawings', 'Text'],
                'deposit_format'    => 'Clear diagrams, maps, or plans compiled in PDF format.',
            ],
            'J' => [
                'code'              => 'J',
                'label'             => 'Class J — Drawings or plastic works of a scientific or technical character',
                'short'             => 'Scientific & technical drawings or plastic works',
                'note'              => 'Technical schematics, scientific diagrams, and instructional physical models.',
                'acceptable_claims' => ['Artwork (2 or 3 Dimensional)', 'Drawings', 'Text', 'Selection, arrangement, coordination of the work\'s elements'],
                'deposit_format'    => 'Electronic drawings or multi-angle photos compiled in PDF format.',
            ],
            'K' => [
                'code'              => 'K',
                'label'             => 'Class K — Photographic works & lantern slides',
                'short'             => 'Photographic works & analogous processes',
                'note'              => 'Includes works produced by a process analogous to photography and lantern slides.',
                'acceptable_claims' => ['Photographs', 'Selection, arrangement, coordination of the work\'s elements'],
                'deposit_format'    => 'Electronic copy of photograph(s) compiled into a PDF portfolio sheet.',
            ],
            'L' => [
                'code'              => 'L',
                'label'             => 'Class L — Audiovisual works and cinematographic works',
                'short'             => 'Audiovisual, film, video & cinematographic works',
                'note'              => 'Works produced by a process analogous to cinematography or making audiovisual recordings.',
                'acceptable_claims' => ['Audiovisual work', 'Selection, arrangement, coordination of the work\'s elements'],
                'deposit_format'    => 'Storyboard/synopsis/screenplay sheet in PDF (submit MPEG-4/AVI recording at IPO desk if required).',
            ],
            'M' => [
                'code'              => 'M',
                'label'             => 'Class M — Pictorial illustrations and advertisements',
                'short'             => 'Pictorial illustrations, ads, packaging & billboards',
                'note'              => 'Includes original graphical designs incorporated in product packagings, boxes, billboards, etc.',
                'acceptable_claims' => ['Artwork (2 or 3 Dimensional)', 'Selection, arrangement, coordination of the work\'s elements', 'Text'],
                'deposit_format'    => 'Clear graphical layout/artwork compiled in PDF format.',
            ],
            'N' => [
                'code'              => 'N',
                'label'             => 'Class N — Computer programs',
                'short'             => 'Computer programs, software, mobile apps & games',
                'note'              => 'Includes mobile applications, web systems, and games. Indicate programming language(s) used.',
                'acceptable_claims' => ['Source Code'],
                'deposit_format'    => 'Manually-coded source code in PDF text format only (reasonable redactions allowed for trade secrets). Executable copies are NOT acceptable.',
            ],
            'O' => [
                'code'              => 'O',
                'label'             => 'Class O — Other literary, scholarly, scientific and artistic works',
                'short'             => 'Other works (board games, flash cards, forms, spreadsheets)',
                'note'              => 'For works not fitting enumerated classes (e.g., board games, playing cards, flash cards, forms, spreadsheets).',
                'acceptable_claims' => ['Artwork (2 or 3 Dimensional)', 'Text', 'Selection, arrangement, coordination of the work\'s elements'],
                'deposit_format'    => 'Complete electronic copy or photos of all elements compiled in PDF format.',
            ],
            'P' => [
                'code'              => 'P',
                'label'             => 'Class P — Sound recordings (Related Rights)',
                'short'             => 'Sound recordings (Related Rights)',
                'note'              => 'Related rights enrollment for sound recordings.',
                'acceptable_claims' => ['Sound recording'],
                'deposit_format'    => 'Recording metadata/track sheet in PDF (submit WAV/MP3 audio file at IPO desk if required).',
            ],
            'Q' => [
                'code'              => 'Q',
                'label'             => 'Class Q — Broadcast recordings (Related Rights)',
                'short'             => 'Broadcast recordings (Related Rights)',
                'note'              => 'Related rights enrollment for broadcast recordings.',
                'acceptable_claims' => ['Broadcast'],
                'deposit_format'    => 'Broadcast program log/transcript in PDF (submit broadcast media copy at IPO desk if required).',
            ],
            'R' => [
                'code'              => 'R',
                'label'             => 'Class R — Audiovisual performance (Related Rights)',
                'short'             => 'Audiovisual performance (Related Rights)',
                'note'              => 'Related rights enrollment for audiovisual performances.',
                'acceptable_claims' => ['Performance'],
                'deposit_format'    => 'Performance documentation/cue sheet in PDF (submit recording media at IPO desk if required).',
            ],
        ];
    }

    /** Official Disclaimers checkbox options (BCRR FORM 2025-1 Page 2). */
    function ipophl_copyright_disclaimers(): array
    {
        return [
            'Text',
            'Script',
            'Architectural work',
            'Sound recording',
            'Source Code',
            'Photographs',
            'Choreographic work',
            'Public domain works',
            'Lyrics',
            'Drawings',
            'Previously published/pre-existing work',
            'Audiovisual work',
            'Musical Composition',
            'Artwork (2 or 3 Dimensional)',
        ];
    }

    /** Official Authorship Claim checkbox options (BCRR FORM 2025-1 Page 2 + Page 3 table). */
    function ipophl_copyright_claims(): array
    {
        return [
            'Text',
            'Script',
            'Architectural work',
            'Sound recording',
            'Source Code',
            'Photographs',
            'Choreographic work',
            'Lyrics',
            'Drawings',
            'Musical Composition',
            'Musical arrangement (For derivative work)',
            'Audiovisual work',
            'Artwork (2 or 3 Dimensional)',
            'Selection, arrangement, coordination of the work\'s elements',
            'Broadcast',
            'Performance',
        ];
    }

    /** Official Types of Derivative Works A–F (BCRR FORM 2025-1 Page 3). */
    function ipophl_copyright_derivative_types(): array
    {
        return [
            'A' => 'A. Dramatization',
            'B' => 'B. Abridgment',
            'C' => 'C. Translation',
            'D' => 'D. Arrangement, and other alteration of literary or artistic works',
            'E' => 'E. Adaptation',
            'F' => 'F. Collection of works or compilations of data and other materials (original by selection/coordination/arrangement)',
        ];
    }

    /** Official Documents Submitted checkboxes (BCRR FORM 2025-1 Page 2). */
    function ipophl_copyright_docs(): array
    {
        return [
            'Copy of the Work',
            'ID Card',
            'Copyright Certificate',
            'SEC or DTI Registration Certificate',
            'Special Power of Attorney (SPA)',
            'Appointment/Designation/Authorization Letter',
            'Contract/Agreement (for commissioned works)',
            'Board Resolution/Secretary\'s Certificate',
            'Deed of Assignment/Exclusive License/Mortgage Agreement',
        ];
    }

    /** Official Type of Applicant values (BCRR FORM 2025-1 Page 1). */
    function ipophl_copyright_applicant_types(): array
    {
        return [
            'Author/Creator/Related Rights Holder',
            'Copyright Owner/Assignee',
            'Licensee',
            'Mortgagee',
            'Employer',
            'Heirs',
            'Other',
        ];
    }

    /** Official Schedule of Fees reference (BCRR FORM 2025-1 Page 3). */
    function ipophl_copyright_fees(): array
    {
        return [
            ['Copyright Enrollment / Recordation of Assignment (NCR)', '₱450', '₱625'],
            ['Copyright Enrollment / Recordation of Assignment (Region)', '₱550', '₱750'],
            ['Copyright Enrollment & Recordation (Combo - NCR)', '₱700', '₱1,050'],
            ['Copyright Enrollment & Recordation (Combo - Region)', '₱800', '₱1,300'],
            ['Bulk Enrollment (10–49 works, same class & author/s)', '₱50–₱200 discount / cert', '₱50–₱200 discount / cert'],
            ['Bulk Enrollment (50+ works, same class & author/s)', '₱200 / certificate', '₱200 / certificate'],
            ['Hardcopy of Original Certificate', '₱370 / certificate', '₱500 / certificate'],
            ['Certified True Copy (CTC) of Certificate', 'Mailing/Courier fee only', '₱600 / certificate'],
        ];
    }

    /** Supplemental BCRR FORM 2025-2 party role choices. */
    function ipophl_copyright_party_roles(): array
    {
        return [
            'Co-author(s)',
            'Additional Copyright owner(s)',
            'Additional Licensee',
            'Additional Mortgagee',
        ];
    }

    /** Utility Model Request (Rev. 01, March 2015) Box VII accompanying documents. */
    function ipophl_um_docs(): array
    {
        return [
            'Separate notarized power of attorney',
            'Copy of general power of attorney',
            'Priority document(s) (see Box No. V)',
            'Cheques for the payment of fees',
            'Physical data carrier containing Sequence Listing in PDF OCR',
        ];
    }

    /** Industrial Design (IPOPHL Form 300) Page 2 accompanying documents. */
    function ipophl_id_docs(): array
    {
        return [
            'Separate notarized power of attorney',
            'Copy of general power of attorney',
            'Priority document/s (see Priority Claim)',
            'Deed of assignment',
            'Cheques for the payment of fees',
            'Statement of compliance to requirements of Free and Prior Informed Consent of Indigenous Cultural Community',
            'Certified true copy of the parent application (Divisional)',
        ];
    }

    /** Utility helpers */
    function ipophl_clean_str($val, int $maxLen = 255): string
    {
        if (is_array($val) || is_object($val)) {
            return '';
        }
        $s = trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', (string) ($val ?? '')));
        if ($maxLen > 0 && mb_strlen($s, 'UTF-8') > $maxLen) {
            $s = mb_substr($s, 0, $maxLen, 'UTF-8');
        }
        return $s;
    }

    function ipophl_clean_int($val, int $min = 0, int $max = 99999): int
    {
        if ($val === '' || $val === null || is_array($val)) {
            return $min;
        }
        $n = (int) $val;
        return max($min, min($max, $n));
    }

    function ipophl_valid_date(string $raw, int $minYear = 1850, ?int $maxYear = null): bool
    {
        $maxY = $maxYear ?? ((int) date('Y') + 1);
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $raw, $m)) {
            return false;
        }
        $y = (int) $m[1];
        $mo = (int) $m[2];
        $d = (int) $m[3];
        if ($y < $minYear || $y > $maxY) {
            return false;
        }
        return checkdate($mo, $d, $y);
    }

    function ipophl_clean_enum($val, array $allowed, string $default = ''): string
    {
        $s = ipophl_clean_str($val, 150);
        return in_array($s, $allowed, true) ? $s : $default;
    }

    function ipophl_clean_checklist($val, array $allowed): array
    {
        if (!is_array($val)) {
            return [];
        }
        $out = [];
        foreach ($val as $item) {
            $s = ipophl_clean_str($item, 200);
            if (in_array($s, $allowed, true) && !in_array($s, $out, true)) {
                $out[] = $s;
            }
        }
        return $out;
    }

    function ipophl_format_display_date(?string $iso): string
    {
        $raw = trim((string) ($iso ?? ''));
        if ($raw === '') {
            return '—';
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw)) {
            return str_replace('-', '/', $raw);
        }
        return $raw;
    }

    function ipophl_format_address(array $a): string
    {
        $parts = array_filter([
            trim((string) ($a['street'] ?? '')),
            trim((string) ($a['city'] ?? '')),
            trim((string) ($a['province'] ?? '')),
            trim((string) ($a['region'] ?? '')),
            trim((string) ($a['country'] ?? '')),
            !empty($a['zip']) ? trim((string) $a['zip']) : '',
        ], static fn($v) => $v !== '');
        return implode(', ', $parts);
    }

    /** Safely decode stored `applications.form_data` JSON. */
    function ipophl_decode_form_data(?string $raw): ?array
    {
        $s = trim((string) ($raw ?? ''));
        if ($s === '') {
            return null;
        }
        $decoded = json_decode($s, true);
        if (!is_array($decoded) || empty($decoded['form_code'])) {
            return null;
        }
        return $decoded;
    }

    // =========================================================================
    // 1. COPYRIGHT PARSER & VALIDATOR (BCRR FORM 2025-1 + BCRR FORM 2025-2)
    // =========================================================================
    function ipophl_parse_copyright_post(array $post, string $title): array
    {
        $errors = [];
        $classes = ipophl_copyright_classes();
        $derivTypes = ipophl_copyright_derivative_types();
        $validAppTypes = ipophl_copyright_applicant_types();
        $validSex = ['Male', 'Female'];
        $validCivil = ['Single', 'Married', 'Widow', 'Separated/Divorced'];
        $validSearch = ['Original Name', 'Anonymous', 'Pseudonym'];
        $validBizReg = ['Registered with DTI', 'Registered with SEC', 'Not applicable', 'Other'];
        $validSubTypes = ['Electronic filing (email submission)', 'Through IPSO', 'Through ITSO'];

        // Filing Metadata (Page 1 Top)
        $subType = ipophl_clean_enum($post['cr_submission_type'] ?? '', $validSubTypes, 'Through ITSO');
        $subDetail = ipophl_clean_str($post['cr_submission_detail'] ?? '', 120);
        if ($subType === 'Through ITSO' && $subDetail === '') {
            $subDetail = 'ZPPSU ITSO';
        }
        $appVolume = ipophl_clean_enum($post['cr_app_volume'] ?? '', ['Single Filing', 'Bulk Filing'], 'Single Filing');
        $bulkCount = $appVolume === 'Bulk Filing' ? ipophl_clean_int($post['cr_bulk_count'] ?? 0, 0, 5000) : 1;
        if ($appVolume === 'Bulk Filing' && $bulkCount < 10) {
            $errors[] = 'Copyright (BCRR 2025-1): Bulk Filing requires a minimum of 10 works of the same class by the same author(s).';
        }
        $domicile = ipophl_clean_enum($post['cr_app_domicile'] ?? '', ['Local Filing', 'International Filing'], 'Local Filing');
        $applicantType = ipophl_clean_enum($post['cr_applicant_type'] ?? '', $validAppTypes, 'Author/Creator/Related Rights Holder');
        $applicantTypeOther = $applicantType === 'Other' ? ipophl_clean_str($post['cr_applicant_type_other'] ?? '', 120) : '';
        if ($applicantType === 'Other' && $applicantTypeOther === '') {
            $errors[] = 'Copyright: Please specify the "Other" Type of Applicant.';
        }
        $agentRep = ipophl_clean_str($post['cr_agent_rep'] ?? '', 180);
        $assetSize = ipophl_clean_enum($post['cr_asset_size'] ?? '', ['Small', 'Big'], 'Small');
        $hardCopy = ipophl_clean_enum($post['cr_hard_copy'] ?? '', ['No', 'Yes'], 'No');
        $hardCopyQty = $hardCopy === 'Yes' ? ipophl_clean_int($post['cr_hard_copy_qty'] ?? 1, 0, 500) : 0;
        if ($hardCopy === 'Yes' && $hardCopyQty < 1) {
            $errors[] = 'Copyright: Please enter a valid quantity (at least 1) for requested hard copy certificates.';
        }

        // Copyright Owner Information (Page 1 Middle)
        $ownerKind = ipophl_clean_enum($post['cr_owner_kind'] ?? '', ['Individual', 'Institutional'], 'Individual');
        $owner = [
            'kind' => $ownerKind,
            'address' => [
                'street'   => ipophl_clean_str($post['cr_owner_street'] ?? '', 180),
                'city'     => ipophl_clean_str($post['cr_owner_city'] ?? '', 100),
                'province' => ipophl_clean_str($post['cr_owner_province'] ?? '', 100),
                'region'   => ipophl_clean_str($post['cr_owner_region'] ?? '', 100),
                'country'  => ipophl_clean_str($post['cr_owner_country'] ?? 'Philippines', 80),
                'zip'      => ipophl_clean_str($post['cr_owner_zip'] ?? '', 20),
            ],
            'email'   => strtolower(ipophl_clean_str($post['cr_owner_email'] ?? '', 150)),
            'contact' => ipophl_clean_str($post['cr_owner_contact'] ?? '', 40),
        ];

        $ownerIsAuthor = 'No';
        if ($ownerKind === 'Individual') {
            $owner['first_name']   = mb_strtoupper(ipophl_clean_str($post['cr_owner_first'] ?? '', 100), 'UTF-8');
            $owner['middle_name']  = mb_strtoupper(ipophl_clean_str($post['cr_owner_middle'] ?? '', 100), 'UTF-8');
            $owner['surname']      = mb_strtoupper(ipophl_clean_str($post['cr_owner_surname'] ?? '', 100), 'UTF-8');
            $owner['suffix']       = mb_strtoupper(ipophl_clean_str($post['cr_owner_suffix'] ?? '', 20), 'UTF-8');
            $owner['isni']         = ipophl_clean_str($post['cr_owner_isni'] ?? '', 40);
            $owner['search_name']  = ipophl_clean_enum($post['cr_owner_search_name'] ?? '', $validSearch, 'Original Name');
            $owner['pseudonym']    = $owner['search_name'] === 'Pseudonym' ? ipophl_clean_str($post['cr_owner_pseudonym'] ?? '', 120) : '';
            $owner['pseudo_isni']  = $owner['search_name'] === 'Pseudonym' ? ipophl_clean_str($post['cr_owner_pseudo_isni'] ?? '', 40) : '';
            $owner['nationality']  = ipophl_clean_str($post['cr_owner_nationality'] ?? '', 60);
            $owner['acr_no']       = ipophl_clean_str($post['cr_owner_acr'] ?? '', 60);
            $owner['dob']          = ipophl_clean_str($post['cr_owner_dob'] ?? '', 10);
            $owner['sex']          = ipophl_clean_enum($post['cr_owner_sex'] ?? '', $validSex, '');
            $owner['civil_status'] = ipophl_clean_enum($post['cr_owner_civil'] ?? '', $validCivil, '');
            $ownerIsAuthor         = ipophl_clean_enum($post['cr_owner_is_author'] ?? '', ['Yes', 'No'], 'Yes');

            if ($owner['first_name'] === '' || $owner['surname'] === '') {
                $errors[] = 'Copyright Owner: First Name and Surname are required.';
            }
            if ($owner['search_name'] === 'Pseudonym' && $owner['pseudonym'] === '') {
                $errors[] = 'Copyright Owner: Please indicate the pseudonym for IPOPHL Copyright Search.';
            }
            if ($owner['nationality'] === '') {
                $errors[] = 'Copyright Owner: Nationality is required.';
            }
            if ($owner['dob'] !== '' && !ipophl_valid_date($owner['dob'], 1900, (int) date('Y'))) {
                $errors[] = 'Copyright Owner: Please provide a valid Date of Birth.';
            }
        } else {
            $owner['institution_name'] = ipophl_clean_str($post['cr_owner_inst_name'] ?? '', 200);
            $owner['isni']             = ipophl_clean_str($post['cr_owner_inst_isni'] ?? '', 40);
            $owner['business_reg']     = ipophl_clean_enum($post['cr_owner_biz_reg'] ?? '', $validBizReg, 'Not applicable');
            $owner['business_reg_other'] = $owner['business_reg'] === 'Other' ? ipophl_clean_str($post['cr_owner_biz_reg_other'] ?? '', 120) : '';
            if ($owner['institution_name'] === '') {
                $errors[] = 'Copyright Owner: Name of School / Company / Organization / Broadcaster is required.';
            }
            if ($owner['business_reg'] === 'Other' && $owner['business_reg_other'] === '') {
                $errors[] = 'Copyright Owner: Please specify the "Other" Business Registration.';
            }
        }

        if ($owner['email'] === '' || !filter_var($owner['email'], FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Copyright Owner: Please enter a valid Email Address.';
        }
        if ($owner['address']['city'] === '' || $owner['address']['country'] === '') {
            $errors[] = 'Copyright Owner: Municipality/City and Country are required.';
        }

        // Author / Creator / Performer (Page 1 Bottom — when Owner != Author or Institutional)
        $author = null;
        if ($ownerKind === 'Institutional' || $ownerIsAuthor === 'No') {
            $author = [
                'first_name'   => mb_strtoupper(ipophl_clean_str($post['cr_auth_first'] ?? '', 100), 'UTF-8'),
                'middle_name'  => mb_strtoupper(ipophl_clean_str($post['cr_auth_middle'] ?? '', 100), 'UTF-8'),
                'surname'      => mb_strtoupper(ipophl_clean_str($post['cr_auth_surname'] ?? '', 100), 'UTF-8'),
                'suffix'       => mb_strtoupper(ipophl_clean_str($post['cr_auth_suffix'] ?? '', 20), 'UTF-8'),
                'isni'         => ipophl_clean_str($post['cr_auth_isni'] ?? '', 40),
                'search_name'  => ipophl_clean_enum($post['cr_auth_search_name'] ?? '', $validSearch, 'Original Name'),
                'pseudonym'    => '',
                'pseudo_isni'  => '',
                'nationality'  => ipophl_clean_str($post['cr_auth_nationality'] ?? '', 60),
                'acr_no'       => ipophl_clean_str($post['cr_auth_acr'] ?? '', 60),
                'dob'          => ipophl_clean_str($post['cr_auth_dob'] ?? '', 10),
                'sex'          => ipophl_clean_enum($post['cr_auth_sex'] ?? '', $validSex, ''),
                'civil_status' => ipophl_clean_enum($post['cr_auth_civil'] ?? '', $validCivil, ''),
                'address' => [
                    'street'   => ipophl_clean_str($post['cr_auth_street'] ?? '', 180),
                    'city'     => ipophl_clean_str($post['cr_auth_city'] ?? '', 100),
                    'province' => ipophl_clean_str($post['cr_auth_province'] ?? '', 100),
                    'region'   => ipophl_clean_str($post['cr_auth_region'] ?? '', 100),
                    'country'  => ipophl_clean_str($post['cr_auth_country'] ?? 'Philippines', 80),
                    'zip'      => ipophl_clean_str($post['cr_auth_zip'] ?? '', 20),
                ],
                'email'   => strtolower(ipophl_clean_str($post['cr_auth_email'] ?? '', 150)),
                'contact' => ipophl_clean_str($post['cr_auth_contact'] ?? '', 40),
            ];
            if ($author['search_name'] === 'Pseudonym') {
                $author['pseudonym'] = ipophl_clean_str($post['cr_auth_pseudonym'] ?? '', 120);
                $author['pseudo_isni'] = ipophl_clean_str($post['cr_auth_pseudo_isni'] ?? '', 40);
                if ($author['pseudonym'] === '') {
                    $errors[] = 'Author / Creator: Please indicate the pseudonym.';
                }
            }
            if ($author['first_name'] === '' || $author['surname'] === '') {
                $errors[] = 'Author / Creator: First Name and Surname are required when the Copyright Owner is not the Author.';
            }
            if ($author['dob'] !== '' && !ipophl_valid_date($author['dob'], 1900, (int) date('Y'))) {
                $errors[] = 'Author / Creator: Please provide a valid Date of Birth.';
            }
            if ($author['email'] !== '' && !filter_var($author['email'], FILTER_VALIDATE_EMAIL)) {
                $errors[] = 'Author / Creator: Please provide a valid Email Address.';
            }
        }

        // Work / Creation / Performance / Broadcast Info (Page 2 Top)
        $classCode = strtoupper(ipophl_clean_str($post['cr_class_code'] ?? '', 4));
        if (!isset($classes[$classCode])) {
            $errors[] = 'Copyright: Please select an official Classification of the Work (Classes A–R).';
        }
        $creationDate = ipophl_clean_str($post['cr_creation_date'] ?? '', 10);
        if ($creationDate === '' || !ipophl_valid_date($creationDate, 1900, (int) date('Y') + 1)) {
            $errors[] = 'Copyright: Please enter a valid Date of Creation / Broadcast / Performance (YYYY-MM-DD, 1900–' . ((int) date('Y') + 1) . ').';
        }
        $stdNumber = ipophl_clean_str($post['cr_std_number'] ?? '', 80);
        $placeCreation = ipophl_clean_str($post['cr_place_creation'] ?? '', 150);
        if ($placeCreation === '') {
            $errors[] = 'Copyright: Please enter the Place of Creation / Broadcast / Performance (City & Country).';
        }

        // Disclaimers
        $hasDisclaimer = ipophl_clean_enum($post['cr_has_disclaimer'] ?? '', ['NONE', 'YES'], 'NONE');
        $disclaimerItems = $hasDisclaimer === 'YES'
            ? ipophl_clean_checklist($post['cr_disclaimers'] ?? [], ipophl_copyright_disclaimers())
            : [];
        $disclaimerOther = $hasDisclaimer === 'YES' ? ipophl_clean_str($post['cr_disclaimer_other'] ?? '', 150) : '';
        if ($hasDisclaimer === 'YES' && empty($disclaimerItems) && $disclaimerOther === '') {
            $errors[] = 'Copyright: Please select or specify at least one disclaimed element when Disclaimer is set to YES.';
        }

        // Authorship Claim
        $claimItems = ipophl_clean_checklist($post['cr_claims'] ?? [], ipophl_copyright_claims());
        $claimOther = ipophl_clean_str($post['cr_claim_other'] ?? '', 150);
        if (empty($claimItems) && $claimOther === '') {
            $errors[] = 'Copyright: Please select at least one Authorship Claim for your work.';
        }

        // Statutory Questions (Page 2 Middle)
        $isDeceased = ipophl_clean_enum($post['cr_is_deceased'] ?? '', ['No', 'Yes'], 'No');
        $dateOfDeath = $isDeceased === 'Yes' ? ipophl_clean_str($post['cr_date_of_death'] ?? '', 10) : '';
        if ($isDeceased === 'Yes' && !ipophl_valid_date($dateOfDeath, 1900, (int) date('Y'))) {
            $errors[] = 'Copyright: Please enter a valid Date of Death for a deceased author/creator.';
        }

        $withCoAuthors = ipophl_clean_enum($post['cr_with_coauthors'] ?? '', ['No', 'Yes'], 'No');

        $isPublished = ipophl_clean_enum($post['cr_is_published'] ?? '', ['No', 'Yes'], 'No');
        $publisherName = $isPublished === 'Yes' ? ipophl_clean_str($post['cr_publisher_name'] ?? '', 180) : '';
        $publisherIsni = $isPublished === 'Yes' ? ipophl_clean_str($post['cr_publisher_isni'] ?? '', 40) : '';
        $pubDate = $isPublished === 'Yes' ? ipophl_clean_str($post['cr_pub_date'] ?? '', 10) : '';
        $pubCountry = $isPublished === 'Yes' ? ipophl_clean_str($post['cr_pub_country'] ?? '', 100) : '';
        if ($isPublished === 'Yes') {
            if ($publisherName === '') $errors[] = 'Copyright: Name of Publisher is required for a published work.';
            if ($pubDate === '' || !ipophl_valid_date($pubDate, 1900, (int) date('Y') + 1)) {
                $errors[] = 'Copyright: Please enter a valid Date of First Publication.';
            }
            if ($pubCountry === '') $errors[] = 'Copyright: Country of First Publication is required for a published work.';
        }

        $isDerivative = ipophl_clean_enum($post['cr_is_derivative'] ?? '', ['No', 'Yes'], 'No');
        $origWorkName = $isDerivative === 'Yes' ? ipophl_clean_str($post['cr_orig_work_name'] ?? '', 200) : '';
        $derivTypeCode = $isDerivative === 'Yes' ? strtoupper(ipophl_clean_str($post['cr_derivative_type'] ?? '', 2)) : '';
        if ($isDerivative === 'Yes') {
            if ($origWorkName === '') $errors[] = 'Copyright: Name of the original work is required for a derivative work.';
            if (!isset($derivTypes[$derivTypeCode])) $errors[] = 'Copyright: Please select the Type of Derivative Work (A–F).';
        }

        $isIksp = ipophl_clean_enum($post['cr_is_iksp'] ?? '', ['No', 'Yes'], 'No');
        $ikspSource = $isIksp === 'Yes' ? ipophl_clean_str($post['cr_iksp_source'] ?? '', 200) : '';
        if ($isIksp === 'Yes' && $ikspSource === '') {
            $errors[] = 'Copyright: Please indicate the Name of IKSP Source / Indigenous Community.';
        }

        $usedAi = ipophl_clean_enum($post['cr_used_ai'] ?? '', ['No', 'Yes'], 'No');
        $aiDetails = $usedAi === 'Yes' ? ipophl_clean_str($post['cr_ai_details'] ?? '', 600) : '';
        if ($usedAi === 'Yes' && $aiDetails === '') {
            $errors[] = 'Copyright: Please indicate the generative AI program used and describe the extent of AI use.';
        }

        $progLangs = ipophl_clean_str($post['cr_prog_langs'] ?? '', 250);
        if ($classCode === 'N' && $progLangs === '') {
            $errors[] = 'Copyright (Class N — Computer Programs): Please indicate the programming language(s) used.';
        }

        // Optional Recordation (Assignment / Exclusive License / Mortgage)
        $recCertNo = ipophl_clean_str($post['cr_rec_cert_no'] ?? '', 80);
        $recIssueDate = ipophl_clean_str($post['cr_rec_issue_date'] ?? '', 10);
        $recIssuedBy = ipophl_clean_enum($post['cr_rec_issued_by'] ?? '', ['IPOPHL', 'NLP', 'Others', ''], '');
        $recIssuedByOther = $recIssuedBy === 'Others' ? ipophl_clean_str($post['cr_rec_issued_by_other'] ?? '', 120) : '';
        if ($recIssueDate !== '' && !ipophl_valid_date($recIssueDate, 1900, (int) date('Y'))) {
            $errors[] = 'Copyright Recordation: Invalid Certificate Issuance Date.';
        }

        // Repeatable BCRR FORM 2025-2 Supplemental Parties
        $parties = [];
        $extraCoAuthors = [];
        $validPartyRoles = ipophl_copyright_party_roles();
        $rawRoles = $post['cr_p_role'] ?? [];
        if (is_array($rawRoles)) {
            $limit = min(count($rawRoles), 25);
            for ($i = 0; $i < $limit; $i++) {
                $pKind = ipophl_clean_enum($post['cr_p_kind'][$i] ?? 'Individual', ['Individual', 'Institutional'], 'Individual');
                $pFirst = mb_strtoupper(ipophl_clean_str($post['cr_p_first'][$i] ?? '', 100), 'UTF-8');
                $pMid = mb_strtoupper(ipophl_clean_str($post['cr_p_middle'][$i] ?? '', 100), 'UTF-8');
                $pSur = mb_strtoupper(ipophl_clean_str($post['cr_p_surname'][$i] ?? '', 100), 'UTF-8');
                $pInst = ipophl_clean_str($post['cr_p_inst'][$i] ?? '', 200);
                // Skip completely blank row
                if ($pKind === 'Individual' && $pFirst === '' && $pSur === '' && $pMid === '') {
                    continue;
                }
                if ($pKind === 'Institutional' && $pInst === '') {
                    continue;
                }
                $pRole = ipophl_clean_enum($rawRoles[$i] ?? '', $validPartyRoles, 'Co-author(s)');
                $pEntry = [
                    'role'    => $pRole,
                    'kind'    => $pKind,
                    'email'   => strtolower(ipophl_clean_str($post['cr_p_email'][$i] ?? '', 150)),
                    'contact' => ipophl_clean_str($post['cr_p_contact'][$i] ?? '', 40),
                    'address' => [
                        'street'   => ipophl_clean_str($post['cr_p_street'][$i] ?? '', 180),
                        'city'     => ipophl_clean_str($post['cr_p_city'][$i] ?? '', 100),
                        'province' => ipophl_clean_str($post['cr_p_province'][$i] ?? '', 100),
                        'region'   => ipophl_clean_str($post['cr_p_region'][$i] ?? '', 100),
                        'country'  => ipophl_clean_str($post['cr_p_country'][$i] ?? 'Philippines', 80),
                        'zip'      => ipophl_clean_str($post['cr_p_zip'][$i] ?? '', 20),
                    ],
                ];
                if ($pKind === 'Individual') {
                    if ($pFirst === '' || $pSur === '') {
                        $errors[] = 'Additional Party #' . ($i + 1) . ' (BCRR 2025-2): Both First Name and Surname are required.';
                        continue;
                    }
                    $pSearch = ipophl_clean_enum($post['cr_p_search_name'][$i] ?? '', $validSearch, 'Original Name');
                    $pDeceased = ipophl_clean_enum($post['cr_p_deceased'][$i] ?? '', ['No', 'Yes'], 'No');
                    $pEntry += [
                        'first_name'    => $pFirst,
                        'middle_name'   => $pMid,
                        'surname'       => $pSur,
                        'suffix'        => mb_strtoupper(ipophl_clean_str($post['cr_p_suffix'][$i] ?? '', 20), 'UTF-8'),
                        'isni'          => ipophl_clean_str($post['cr_p_isni'][$i] ?? '', 40),
                        'search_name'   => $pSearch,
                        'pseudonym'     => $pSearch === 'Pseudonym' ? ipophl_clean_str($post['cr_p_pseudonym'][$i] ?? '', 120) : '',
                        'pseudo_isni'   => $pSearch === 'Pseudonym' ? ipophl_clean_str($post['cr_p_pseudo_isni'][$i] ?? '', 40) : '',
                        'nationality'   => ipophl_clean_str($post['cr_p_nationality'][$i] ?? 'Filipino', 60),
                        'acr_no'        => ipophl_clean_str($post['cr_p_acr'][$i] ?? '', 60),
                        'dob'           => ipophl_clean_str($post['cr_p_dob'][$i] ?? '', 10),
                        'sex'           => ipophl_clean_enum($post['cr_p_sex'][$i] ?? '', $validSex, ''),
                        'civil_status'  => ipophl_clean_enum($post['cr_p_civil'][$i] ?? '', $validCivil, ''),
                        'deceased'      => $pDeceased,
                        'date_of_death' => $pDeceased === 'Yes' ? ipophl_clean_str($post['cr_p_dod'][$i] ?? '', 10) : '',
                    ];
                    if ($pRole === 'Co-author(s)') {
                        $midAlpha = ($pMid !== '' && $pMid !== 'N/A') ? preg_replace('/[^A-Za-z]/', '', $pMid) : '';
                        $miNorm = $midAlpha !== '' ? normalize_middle_initial(strlen($midAlpha) > 2 ? substr($midAlpha, 0, 1) : $midAlpha) : '';
                        $extraCoAuthors[] = format_person_name($pSur, $pFirst, $miNorm);
                    }
                } else {
                    $pBiz = ipophl_clean_enum($post['cr_p_biz_reg'][$i] ?? '', $validBizReg, 'Not applicable');
                    $pEntry += [
                        'institution_name'   => $pInst,
                        'isni'               => ipophl_clean_str($post['cr_p_inst_isni'][$i] ?? '', 40),
                        'business_reg'       => $pBiz,
                        'business_reg_other' => $pBiz === 'Other' ? ipophl_clean_str($post['cr_p_biz_other'][$i] ?? '', 120) : '',
                    ];
                }
                $parties[] = $pEntry;
            }
        }
        if ($withCoAuthors === 'Yes' && empty($parties)) {
            // Also accept if user added co-author in Step 1
            $hasStep1Co = false;
            if (!empty($post['co_last']) && is_array($post['co_last'])) {
                foreach ($post['co_last'] as $ci => $cl) {
                    if (trim((string) $cl) !== '' && trim((string) ($post['co_first'][$ci] ?? '')) !== '') {
                        $hasStep1Co = true;
                        break;
                    }
                }
            }
            if (!$hasStep1Co) {
                $errors[] = 'Copyright: You marked "With co-author(s) = Yes" — please add at least one supplemental party entry (BCRR Form 2025-2) or switch to No.';
            }
        }

        // Documents submitted checklist (Step 3)
        $docsChecked = ipophl_clean_checklist($post['cr_docs'] ?? [], ipophl_copyright_docs());
        $docsOther = ipophl_clean_str($post['cr_docs_other'] ?? '', 200);

        // Consents (Step 4)
        $ipDepotConsent = ipophl_clean_enum($post['cr_ip_depot_consent'] ?? '', ['YES', 'NO'], '');
        if ($ipDepotConsent === '') {
            $errors[] = 'Copyright (Step 4): Please choose YES or NO for the IPOPHL IP Depot commercialization/licensing consent.';
        }
        $privacyConsent = ipophl_clean_enum($post['ipophl_privacy_consent'] ?? '', ['AGREE', 'DISAGREE'], '');
        if ($privacyConsent !== 'AGREE') {
            $errors[] = 'Data Privacy Statement (RA 10173): You must select "I/WE AGREE" before submitting your enrollment.';
        }

        $classMeta = $classes[$classCode] ?? ['label' => $classCode];
        $formData = [
            'form_code'      => 'BCRR-2025-1',
            'form_title'     => 'IPOPHL Copyright Registry Enrollment Form (BCRR FORM 2025-1)',
            'schema_version' => 1,
            'filing' => [
                'submission_type'      => $subType,
                'submission_detail'    => $subDetail,
                'application_volume'   => $appVolume,
                'bulk_count'           => $bulkCount,
                'domicile'             => $domicile,
                'applicant_type'       => $applicantType,
                'applicant_type_other' => $applicantTypeOther,
                'agent_representative' => $agentRep,
                'asset_size'           => $assetSize === 'Big' ? 'Big (exceeding ₱100M)' : 'Small (not exceeding ₱100M)',
                'hard_copy_requested'  => $hardCopy,
                'hard_copy_qty'        => $hardCopyQty,
            ],
            'owner'           => $owner,
            'owner_is_author' => $ownerKind === 'Individual' ? $ownerIsAuthor : 'No',
            'author'          => $author,
            'work' => [
                'title'             => $title,
                'class_code'        => $classCode,
                'class_label'       => $classMeta['label'] ?? ('Class ' . $classCode),
                'date_of_creation'  => $creationDate,
                'standard_number'   => $stdNumber,
                'place_of_creation' => $placeCreation,
                'has_disclaimer'    => $hasDisclaimer,
                'disclaimers'       => $disclaimerItems,
                'disclaimer_other'  => $disclaimerOther,
                'authorship_claims' => $claimItems,
                'claim_other'       => $claimOther,
                'prog_languages'    => $progLangs,
            ],
            'declarations' => [
                'author_deceased'    => $isDeceased,
                'date_of_death'      => $dateOfDeath,
                'with_coauthors'     => $withCoAuthors,
                'is_published'       => $isPublished,
                'publisher_name'     => $publisherName,
                'publisher_isni'     => $publisherIsni,
                'first_pub_date'     => $pubDate,
                'first_pub_country'  => $pubCountry,
                'is_derivative'      => $isDerivative,
                'original_work_name' => $origWorkName,
                'derivative_code'    => $derivTypeCode,
                'derivative_label'   => $derivTypes[$derivTypeCode] ?? '',
                'is_iksp'            => $isIksp,
                'iksp_source'        => $ikspSource,
                'used_generative_ai' => $usedAi,
                'ai_details'         => $aiDetails,
            ],
            'recordation' => [
                'certificate_no'  => $recCertNo,
                'issuance_date'   => $recIssueDate,
                'issued_by'       => $recIssuedBy,
                'issued_by_other' => $recIssuedByOther,
            ],
            'supplemental_parties' => $parties,
            'documents_submitted'  => [
                'items' => $docsChecked,
                'other' => $docsOther,
            ],
            'consents' => [
                'ip_depot'     => $ipDepotConsent,
                'data_privacy' => $privacyConsent,
            ],
        ];

        // Human-readable plain-text fallback for `applications.description`
        $claimsStr = implode(', ', array_filter(array_merge($claimItems, $claimOther !== '' ? ['Others: ' . $claimOther] : [])));
        $discStr = $hasDisclaimer === 'NONE'
            ? 'NONE (All parts created by the author/s)'
            : implode(', ', array_filter(array_merge($disclaimerItems, $disclaimerOther !== '' ? ['Others: ' . $disclaimerOther] : [])));
        $ownerDisplay = $ownerKind === 'Institutional'
            ? $owner['institution_name']
            : trim($owner['surname'] . ', ' . $owner['first_name'] . ($owner['middle_name'] !== '' && $owner['middle_name'] !== 'N/A' ? ' ' . $owner['middle_name'] : ''));

        $lines = [
            '=== COPYRIGHT REGISTRY ENROLLMENT (BCRR FORM 2025-1) ===',
            '1. CLASSIFICATION OF THE WORK: ' . ($classMeta['label'] ?? $classCode),
            '2. FILING TYPE: ' . $appVolume . ($appVolume === 'Bulk Filing' ? " ({$bulkCount} works)" : '') . ' · ' . $domicile . ' · ' . $subType . ($subDetail !== '' ? " ({$subDetail})" : ''),
            '3. COPYRIGHT OWNER (' . $ownerKind . '): ' . $ownerDisplay . ' (' . $owner['email'] . ')',
            '4. DATE & PLACE OF CREATION: ' . ipophl_format_display_date($creationDate) . ' — ' . $placeCreation,
            '5. AUTHORSHIP CLAIM: ' . ($claimsStr ?: '—'),
            '6. DISCLAIMERS: ' . ($discStr ?: 'NONE'),
            '7. PUBLICATION STATUS: ' . ($isPublished === 'Yes' ? "Published — {$publisherName} ({$pubCountry}, " . ipophl_format_display_date($pubDate) . ')' : 'Unpublished'),
            '8. DERIVATIVE WORK: ' . ($isDerivative === 'Yes' ? "{$origWorkName} (" . ($derivTypes[$derivTypeCode] ?? '') . ')' : 'No'),
            '9. INDIGENOUS KNOWLEDGE (IKSP): ' . ($isIksp === 'Yes' ? "Yes — {$ikspSource}" : 'No'),
            '10. GENERATIVE AI USED: ' . ($usedAi === 'Yes' ? "Yes — {$aiDetails}" : 'No'),
        ];
        if ($classCode === 'N' && $progLangs !== '') {
            $lines[] = '11. PROGRAMMING LANGUAGE(S) (CLASS N): ' . $progLangs;
        }
        if (!empty($parties)) {
            $lines[] = '12. SUPPLEMENTAL PARTIES (BCRR 2025-2): ' . count($parties) . ' additional entry(ies)';
        }
        $lines[] = '13. CONSENTS: IP Depot = ' . $ipDepotConsent . ' · RA 10173 Data Privacy = ' . $privacyConsent;

        return [
            'errors'           => $errors,
            'form_data'        => $formData,
            'compiled_text'    => implode("\n", $lines),
            'extra_co_authors' => $extraCoAuthors,
        ];
    }

    // =========================================================================
    // 2. UTILITY MODEL PARSER & VALIDATOR (Rev. 01, March 2015)
    // =========================================================================
    function ipophl_parse_utility_model_post(array $post, string $title): array
    {
        $errors = [];

        // Box II — Applicant
        $appRole = ipophl_clean_enum($post['um_app_role'] ?? '', ['Applicant and Maker', 'Applicant only'], 'Applicant and Maker');
        $appName = mb_strtoupper(ipophl_clean_str($post['um_app_name'] ?? '', 200), 'UTF-8');
        $appAddr = ipophl_clean_str($post['um_app_address'] ?? '', 300);
        $appTel = ipophl_clean_str($post['um_app_tel'] ?? '', 50);
        $appFax = ipophl_clean_str($post['um_app_fax'] ?? '', 50);
        $appEmail = strtolower(ipophl_clean_str($post['um_app_email'] ?? '', 150));
        $appNat = ipophl_clean_str($post['um_app_nationality'] ?? '', 80);
        $appRes = ipophl_clean_str($post['um_app_residence'] ?? '', 80);

        if ($appName === '') $errors[] = 'Utility Model (Box II): Applicant Name is required.';
        if ($appAddr === '') $errors[] = 'Utility Model (Box II): Applicant Address is required.';
        if ($appEmail === '' || !filter_var($appEmail, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Utility Model (Box II): Please enter a valid Applicant E-Mail Address.';
        }
        if ($appNat === '') $errors[] = 'Utility Model (Box II): Country of Nationality is required.';
        if ($appRes === '') $errors[] = 'Utility Model (Box II): Country of Residence is required.';

        // Box III — Maker/s (repeatable + Supplemental Box overflow)
        $makers = [];
        $extraCoAuthors = [];
        $rawMNames = $post['um_maker_name'] ?? [];
        if (is_array($rawMNames)) {
            $limit = min(count($rawMNames), 25);
            for ($i = 0; $i < $limit; $i++) {
                $mName = mb_strtoupper(ipophl_clean_str($rawMNames[$i] ?? '', 200), 'UTF-8');
                $mAddr = ipophl_clean_str($post['um_maker_address'][$i] ?? '', 300);
                if ($mName === '' && $mAddr === '') {
                    continue;
                }
                if ($mName === '') {
                    $errors[] = 'Utility Model (Box III, Maker #' . ($i + 1) . '): Maker name is required.';
                    continue;
                }
                $mRole = ipophl_clean_enum($post['um_maker_role'][$i] ?? '', ['Applicant and Maker', 'Maker only'], 'Maker only');
                $mNat = ipophl_clean_str($post['um_maker_nationality'][$i] ?? '', 80);
                $mRes = ipophl_clean_str($post['um_maker_residence'][$i] ?? '', 80);
                if ($mRole === 'Applicant and Maker' && ($mNat === '' || $mRes === '')) {
                    $errors[] = 'Utility Model (Box III, Maker #' . ($i + 1) . '): Nationality and Country of Residence are required when marked "Applicant and Maker".';
                }
                $makers[] = [
                    'role'        => $mRole,
                    'name'        => $mName,
                    'address'     => $mAddr,
                    'nationality' => $mNat,
                    'residence'   => $mRes,
                ];
                if ($mName !== $appName) {
                    $extraCoAuthors[] = $mName;
                }
            }
        }
        if ($appRole === 'Applicant only' && empty($makers)) {
            $errors[] = 'Utility Model (Box III): Please enter at least one Maker since the Applicant in Box II is "Applicant only".';
        }

        // Box IV — Agent / Common Representative (optional)
        $agent = [
            'name_address' => ipophl_clean_str($post['um_agent_name_address'] ?? '', 400),
            'tel'          => ipophl_clean_str($post['um_agent_tel'] ?? '', 50),
            'fax'          => ipophl_clean_str($post['um_agent_fax'] ?? '', 50),
            'email'        => strtolower(ipophl_clean_str($post['um_agent_email'] ?? '', 150)),
        ];
        if ($agent['email'] !== '' && !filter_var($agent['email'], FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Utility Model (Box IV): Please enter a valid Agent E-Mail Address.';
        }

        // Box V — Priority Claims (optional repeatable)
        $priorities = [];
        $rawPCountry = $post['um_prio_country'] ?? [];
        if (is_array($rawPCountry)) {
            $limit = min(count($rawPCountry), 15);
            for ($i = 0; $i < $limit; $i++) {
                $pc = ipophl_clean_str($rawPCountry[$i] ?? '', 100);
                $pd = ipophl_clean_str($post['um_prio_date'][$i] ?? '', 10);
                $pn = ipophl_clean_str($post['um_prio_no'][$i] ?? '', 80);
                if ($pc === '' && $pd === '' && $pn === '') continue;
                if ($pc === '' || $pn === '' || !ipophl_valid_date($pd, 1950, (int) date('Y'))) {
                    $errors[] = 'Utility Model (Box V, Priority #' . ($i + 1) . '): Provide country, valid filing date, and application number.';
                    continue;
                }
                $priorities[] = ['country' => $pc, 'filing_date' => $pd, 'application_no' => $pn];
            }
        }

        // Box VII — Checklist & Sheet Counts (Step 3)
        $sheets = [
            'request'          => ipophl_clean_int($post['um_sheets_request'] ?? 0, 0, 9999),
            'description'      => ipophl_clean_int($post['um_sheets_description'] ?? 0, 0, 9999),
            'claims'           => ipophl_clean_int($post['um_sheets_claims'] ?? 0, 0, 9999),
            'abstract'         => ipophl_clean_int($post['um_sheets_abstract'] ?? 0, 0, 9999),
            'drawings'         => ipophl_clean_int($post['um_sheets_drawings'] ?? 0, 0, 9999),
            'seq_paper'        => !empty($post['um_seq_paper_chk']) ? 1 : 0,
            'seq_paper_sheets' => !empty($post['um_seq_paper_chk']) ? ipophl_clean_int($post['um_sheets_seq_paper'] ?? 0, 0, 9999) : 0,
            'seq_pdf'          => !empty($post['um_seq_pdf_chk']) ? 1 : 0,
            'seq_pdf_sheets'   => !empty($post['um_seq_pdf_chk']) ? ipophl_clean_int($post['um_sheets_seq_pdf'] ?? 0, 0, 9999) : 0,
        ];
        $sheets['total'] = $sheets['request'] + $sheets['description'] + $sheets['claims'] + $sheets['abstract']
            + $sheets['drawings'] + $sheets['seq_paper_sheets'] + $sheets['seq_pdf_sheets'];
        $abstractFig = ipophl_clean_str($post['um_abstract_figure'] ?? '', 40);

        $accDocs = ipophl_clean_checklist($post['um_docs'] ?? [], ipophl_um_docs());
        $accDocsOther = ipophl_clean_str($post['um_docs_other'] ?? '', 200);
        $supplementalBox = ipophl_clean_str($post['um_supplemental_box'] ?? '', 3000);

        // Optional inline Technical Summary card (for quick evaluator preview)
        $techSummary = [
            'device_field'       => ipophl_clean_str($post['um_device_field'] ?? '', 250),
            'existing_drawback'  => ipophl_clean_str($post['um_existing_drawback'] ?? '', 2000),
            'construction'       => ipophl_clean_str($post['um_technical_construction'] ?? '', 2000),
            'operational_gain'   => ipophl_clean_str($post['um_operational_benefit'] ?? '', 2000),
            'prototype_status'   => ipophl_clean_str($post['um_prototype_status'] ?? '', 120),
        ];

        $privacyConsent = ipophl_clean_enum($post['ipophl_privacy_consent'] ?? '', ['AGREE', 'DISAGREE'], '');
        if ($privacyConsent !== 'AGREE') {
            $errors[] = 'Data Privacy Statement (RA 10173): You must select "I/WE AGREE" before submitting your request.';
        }

        $formData = [
            'form_code'      => 'IPOPHL-UM-2015',
            'form_title'     => 'Request for the Registration of a Utility Model (Rev. 01, March 2015)',
            'schema_version' => 1,
            'title'          => $title,
            'applicant' => [
                'role'        => $appRole,
                'name'        => $appName,
                'address'     => $appAddr,
                'tel'         => $appTel,
                'fax'         => $appFax,
                'email'       => $appEmail,
                'nationality' => $appNat,
                'residence'   => $appRes,
            ],
            'makers'           => $makers,
            'agent'            => $agent,
            'priority_claims'  => $priorities,
            'checklist' => [
                'sheets'          => $sheets,
                'abstract_figure' => $abstractFig,
                'items'           => $accDocs,
                'other'           => $accDocsOther,
            ],
            'supplemental_box'  => $supplementalBox,
            'technical_summary' => $techSummary,
            'consents'          => ['data_privacy' => $privacyConsent],
        ];

        $lines = [
            '=== REQUEST FOR REGISTRATION OF A UTILITY MODEL (REV. 01) ===',
            '1. BOX II — APPLICANT (' . $appRole . '): ' . $appName . ' | ' . $appAddr . ' | ' . $appEmail . " (Nationality: {$appNat}; Residence: {$appRes})",
            '2. BOX III — ADDITIONAL MAKER(S): ' . (empty($makers) ? 'Same as Applicant' : implode('; ', array_map(fn($m) => $m['name'] . ' (' . $m['role'] . ')', $makers))),
            '3. BOX V — PRIORITY CLAIMS: ' . (empty($priorities) ? 'None' : count($priorities) . ' claim(s)'),
            '4. BOX VII — TOTAL SHEETS: ' . $sheets['total'] . " sheet(s) (Req:{$sheets['request']}, Desc:{$sheets['description']}, Claims:{$sheets['claims']}, Abs:{$sheets['abstract']}, Draw:{$sheets['drawings']})",
        ];
        if ($techSummary['device_field'] !== '') {
            $lines[] = '5. APPARATUS FIELD: ' . $techSummary['device_field'];
        }
        if ($techSummary['construction'] !== '') {
            $lines[] = '6. STRUCTURAL CONSTRUCTION SUMMARY: ' . $techSummary['construction'];
        }
        if ($techSummary['operational_gain'] !== '') {
            $lines[] = '7. OPERATIONAL UTILITY: ' . $techSummary['operational_gain'];
        }
        if ($supplementalBox !== '') {
            $lines[] = '8. SUPPLEMENTAL BOX NOTES: ' . $supplementalBox;
        }

        return [
            'errors'           => $errors,
            'form_data'        => $formData,
            'compiled_text'    => implode("\n", $lines),
            'extra_co_authors' => $extraCoAuthors,
        ];
    }

    // =========================================================================
    // 3. INDUSTRIAL DESIGN PARSER & VALIDATOR (IPOPHL Form 300)
    // =========================================================================
    function ipophl_parse_industrial_design_post(array $post, string $title): array
    {
        $errors = [];
        $validFilingAttrs = ['Direct', 'Divisional', 'w/ Claim of Priority', 'Embodiment/s'];
        $validAppTypes = ['Individual', 'Company / Corporation', 'School', 'Government'];
        $validSex = ['Male', 'Female'];
        $validDelivery = ['Pickup at IPOPHL', 'Mail to Applicant', 'Mail to Agent / Authorized Representative'];

        $filingAttrs = ipophl_clean_checklist($post['id_filing_attrs'] ?? [], $validFilingAttrs);
        if (empty($filingAttrs)) {
            $filingAttrs = ['Direct'];
        }
        $isDivisional = in_array('Divisional', $filingAttrs, true);
        $hasPriority = in_array('w/ Claim of Priority', $filingAttrs, true);

        // Divisional Info
        $divParentNo = $isDivisional ? ipophl_clean_str($post['id_div_parent_no'] ?? '', 80) : '';
        $divParentDate = $isDivisional ? ipophl_clean_str($post['id_div_parent_date'] ?? '', 10) : '';
        if ($isDivisional) {
            if ($divParentNo === '') $errors[] = 'Industrial Design (Form 300): Parent Application No. is required for Divisional applications.';
            if (!ipophl_valid_date($divParentDate, 1950, (int) date('Y'))) {
                $errors[] = 'Industrial Design (Form 300): Please enter a valid Parent Application Filing Date.';
            }
        }

        // Priority Claims
        $priorities = [];
        if ($hasPriority) {
            $rawPNo = $post['id_prio_no'] ?? [];
            if (is_array($rawPNo)) {
                $limit = min(count($rawPNo), 15);
                for ($i = 0; $i < $limit; $i++) {
                    $pn = ipophl_clean_str($rawPNo[$i] ?? '', 80);
                    $pd = ipophl_clean_str($post['id_prio_date'][$i] ?? '', 10);
                    $pc = ipophl_clean_str($post['id_prio_country'][$i] ?? '', 100);
                    $pCert = ipophl_clean_enum($post['id_prio_cert'][$i] ?? 'No', ['Yes', 'No'], 'No');
                    if ($pn === '' && $pd === '' && $pc === '') continue;
                    if ($pn === '' || $pc === '' || !ipophl_valid_date($pd, 1950, (int) date('Y'))) {
                        $errors[] = 'Industrial Design (Priority Claim #' . ($i + 1) . '): Enter application no., valid filing date, and country.';
                        continue;
                    }
                    $priorities[] = ['application_no' => $pn, 'filing_date' => $pd, 'country' => $pc, 'certified_copy' => $pCert];
                }
            }
            if (empty($priorities)) {
                $errors[] = 'Industrial Design (Form 300): You selected "w/ Claim of Priority" — please add at least one prior foreign application.';
            }
        }

        // Applicant Information
        $appType = ipophl_clean_enum($post['id_app_type'] ?? '', $validAppTypes, 'Individual');
        $entitySize = ipophl_clean_enum($post['id_entity_size'] ?? '', ['Small', 'Big'], 'Small');
        $orgName = $appType !== 'Individual' ? ipophl_clean_str($post['id_org_name'] ?? '', 200) : '';
        $position = $appType !== 'Individual' ? ipophl_clean_str($post['id_position'] ?? '', 120) : '';
        if ($appType !== 'Individual' && $orgName === '') {
            $errors[] = 'Industrial Design (Applicant Info): Name of Company / Corporation / Government Agency / School is required.';
        }

        $appLast = mb_strtoupper(ipophl_clean_str($post['id_app_last'] ?? '', 100), 'UTF-8');
        $appFirst = mb_strtoupper(ipophl_clean_str($post['id_app_first'] ?? '', 100), 'UTF-8');
        $appMiddle = mb_strtoupper(ipophl_clean_str($post['id_app_middle'] ?? '', 100), 'UTF-8');
        $appSex = ipophl_clean_enum($post['id_app_sex'] ?? '', $validSex, '');
        $appIsDesigner = !empty($post['id_app_is_designer']);
        $appAddr = [
            'street'   => ipophl_clean_str($post['id_app_street'] ?? '', 200),
            'city'     => ipophl_clean_str($post['id_app_city'] ?? '', 100),
            'province' => ipophl_clean_str($post['id_app_province'] ?? '', 100),
            'zip'      => ipophl_clean_str($post['id_app_zip'] ?? '', 20),
            'country'  => ipophl_clean_str($post['id_app_country'] ?? 'Philippines', 80),
        ];
        $appContact = ipophl_clean_str($post['id_app_contact'] ?? '', 40);
        $appEmail = strtolower(ipophl_clean_str($post['id_app_email'] ?? '', 150));
        $appNat = ipophl_clean_str($post['id_app_nationality'] ?? '', 60);

        if ($appLast === '' || $appFirst === '') $errors[] = 'Industrial Design (Applicant Info): Last Name and First Name are required.';
        if ($appEmail === '' || !filter_var($appEmail, FILTER_VALIDATE_EMAIL)) $errors[] = 'Industrial Design (Applicant Info): A valid Email Address is required.';
        if ($appAddr['city'] === '' || $appAddr['country'] === '') $errors[] = 'Industrial Design (Applicant Info): Town/City and Country of Residence are required.';
        if ($appNat === '') $errors[] = 'Industrial Design (Applicant Info): Nationality is required.';

        // Designer(s) Information (required if !appIsDesigner, optional co-designers always allowed)
        $designers = [];
        $extraCoAuthors = [];
        $rawDLast = $post['id_des_last'] ?? [];
        if (is_array($rawDLast)) {
            $limit = min(count($rawDLast), 25);
            for ($i = 0; $i < $limit; $i++) {
                $dl = mb_strtoupper(ipophl_clean_str($rawDLast[$i] ?? '', 100), 'UTF-8');
                $df = mb_strtoupper(ipophl_clean_str($post['id_des_first'][$i] ?? '', 100), 'UTF-8');
                $dm = mb_strtoupper(ipophl_clean_str($post['id_des_middle'][$i] ?? '', 100), 'UTF-8');
                if ($dl === '' && $df === '' && $dm === '') continue;
                if ($dl === '' || $df === '') {
                    $errors[] = 'Industrial Design (Designer #' . ($i + 1) . '): Both Last Name and First Name are required.';
                    continue;
                }
                $dEmail = strtolower(ipophl_clean_str($post['id_des_email'][$i] ?? '', 150));
                if ($dEmail !== '' && !filter_var($dEmail, FILTER_VALIDATE_EMAIL)) {
                    $errors[] = 'Industrial Design (Designer #' . ($i + 1) . '): Invalid Email Address.';
                }
                $designers[] = [
                    'last_name'   => $dl,
                    'first_name'  => $df,
                    'middle_name' => $dm,
                    'sex'         => ipophl_clean_enum($post['id_des_sex'][$i] ?? '', $validSex, ''),
                    'address' => [
                        'street'   => ipophl_clean_str($post['id_des_street'][$i] ?? '', 200),
                        'city'     => ipophl_clean_str($post['id_des_city'][$i] ?? '', 100),
                        'province' => ipophl_clean_str($post['id_des_province'][$i] ?? '', 100),
                        'zip'      => ipophl_clean_str($post['id_des_zip'][$i] ?? '', 20),
                        'country'  => ipophl_clean_str($post['id_des_country'][$i] ?? 'Philippines', 80),
                    ],
                    'contact'     => ipophl_clean_str($post['id_des_contact'][$i] ?? '', 40),
                    'email'       => $dEmail,
                    'nationality' => ipophl_clean_str($post['id_des_nationality'][$i] ?? 'Filipino', 60),
                ];
                $midAlpha = ($dm !== '' && $dm !== 'N/A') ? preg_replace('/[^A-Za-z]/', '', $dm) : '';
                $miNorm = $midAlpha !== '' ? normalize_middle_initial(strlen($midAlpha) > 2 ? substr($midAlpha, 0, 1) : $midAlpha) : '';
                $extraCoAuthors[] = format_person_name($dl, $df, $miNorm);
            }
        }
        if (!$appIsDesigner && empty($designers)) {
            $errors[] = 'Industrial Design (Form 300): Please provide at least one Designer (or check "The Applicant is also the Designer").';
        }

        // Resident Agent / Authorized Representative (optional)
        $agentEmail = strtolower(ipophl_clean_str($post['id_agent_email'] ?? '', 150));
        if ($agentEmail !== '' && !filter_var($agentEmail, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Industrial Design (Resident Agent): Invalid Email Address.';
        }
        $agent = [
            'agent_no'    => ipophl_clean_str($post['id_agent_no'] ?? '', 60),
            'company'     => ipophl_clean_str($post['id_agent_company'] ?? '', 180),
            'position'    => ipophl_clean_str($post['id_agent_position'] ?? '', 100),
            'sex'         => ipophl_clean_enum($post['id_agent_sex'] ?? '', $validSex, ''),
            'last_name'   => mb_strtoupper(ipophl_clean_str($post['id_agent_last'] ?? '', 100), 'UTF-8'),
            'first_name'  => mb_strtoupper(ipophl_clean_str($post['id_agent_first'] ?? '', 100), 'UTF-8'),
            'middle_name' => mb_strtoupper(ipophl_clean_str($post['id_agent_middle'] ?? '', 100), 'UTF-8'),
            'address' => [
                'street'   => ipophl_clean_str($post['id_agent_street'] ?? '', 200),
                'city'     => ipophl_clean_str($post['id_agent_city'] ?? '', 100),
                'province' => ipophl_clean_str($post['id_agent_province'] ?? '', 100),
                'zip'      => ipophl_clean_str($post['id_agent_zip'] ?? '', 20),
                'country'  => ipophl_clean_str($post['id_agent_country'] ?? '', 80),
            ],
            'contact'     => ipophl_clean_str($post['id_agent_contact'] ?? '', 40),
            'email'       => $agentEmail,
            'nationality' => ipophl_clean_str($post['id_agent_nationality'] ?? '', 60),
        ];

        // Page 2 Checklist & Sheet Counts (Step 3)
        $sheets = [
            'request'     => ipophl_clean_int($post['id_sheets_request'] ?? 0, 0, 9999),
            'description' => ipophl_clean_int($post['id_sheets_description'] ?? 0, 0, 9999),
            'claims'      => ipophl_clean_int($post['id_sheets_claims'] ?? 0, 0, 9999),
            'drawings'    => ipophl_clean_int($post['id_sheets_drawings'] ?? 0, 0, 9999),
        ];
        $sheets['total'] = $sheets['request'] + $sheets['description'] + $sheets['claims'] + $sheets['drawings'];
        $accDocs = ipophl_clean_checklist($post['id_docs'] ?? [], ipophl_id_docs());
        $accDocsOther = ipophl_clean_str($post['id_docs_other'] ?? '', 200);
        $abstractFig = ipophl_clean_str($post['id_abstract_figure'] ?? '', 40);
        $embodiments = ipophl_clean_int($post['id_embodiments'] ?? 1, 1, 500);
        $deliveryMethod = ipophl_clean_enum($post['id_delivery_method'] ?? '', $validDelivery, 'Pickup at IPOPHL');

        // Mandatory Additional Information (RA 10055 — Traditional Knowledge & IKSP)
        $hasTk = ipophl_clean_enum($post['id_has_tk'] ?? '', ['No', 'Yes'], 'No');
        $tkDetails = $hasTk === 'Yes' ? ipophl_clean_str($post['id_tk_details'] ?? '', 400) : '';
        if ($hasTk === 'Yes' && $tkDetails === '') {
            $errors[] = 'Industrial Design (Mandatory RA 10055): Please specify the nature and source of origin of Traditional Knowledge.';
        }

        $hasIksp = ipophl_clean_enum($post['id_has_iksp'] ?? '', ['No', 'Yes'], 'No');
        $ikspDetails = $hasIksp === 'Yes' ? ipophl_clean_str($post['id_iksp_details'] ?? '', 400) : '';
        if ($hasIksp === 'Yes' && $ikspDetails === '') {
            $errors[] = 'Industrial Design (Mandatory RA 10055): Please specify the nature and source of origin of Indigenous Knowledge Systems and Practices (IKSP).';
        }

        // Optional inline Technical Summary card (for quick evaluator preview)
        $techSummary = [
            'article_name'    => ipophl_clean_str($post['id_article_name'] ?? '', 200),
            'locarno_class'   => ipophl_clean_str($post['id_locarno_class'] ?? '', 150),
            'visual_features' => ipophl_clean_str($post['id_visual_features'] ?? '', 2000),
            'novelty_stmt'    => ipophl_clean_str($post['id_novelty_statement'] ?? '', 2000),
        ];

        $privacyConsent = ipophl_clean_enum($post['ipophl_privacy_consent'] ?? '', ['AGREE', 'DISAGREE'], '');
        if ($privacyConsent !== 'AGREE') {
            $errors[] = 'Data Privacy Statement (RA 10173): You must select "I/WE AGREE" before submitting your request.';
        }

        $formData = [
            'form_code'         => 'IPOPHL-FORM-300',
            'form_title'        => 'Industrial Design Registration Request (IPOPHL Form 300)',
            'schema_version'    => 1,
            'title'             => $title,
            'filing_attributes' => $filingAttrs,
            'divisional'        => $isDivisional ? ['parent_no' => $divParentNo, 'parent_date' => $divParentDate] : null,
            'priority_claims'   => $priorities,
            'applicant' => [
                'type'        => $appType,
                'entity_size' => $entitySize === 'Big' ? 'Big (Total Assets > ₱100M)' : 'Small (Total Assets ≤ ₱100M)',
                'org_name'    => $orgName,
                'position'    => $position,
                'last_name'   => $appLast,
                'first_name'  => $appFirst,
                'middle_name' => $appMiddle,
                'sex'         => $appSex,
                'is_designer' => $appIsDesigner,
                'address'     => $appAddr,
                'contact'     => $appContact,
                'email'       => $appEmail,
                'nationality' => $appNat,
            ],
            'designers' => $designers,
            'agent'     => $agent,
            'checklist' => [
                'sheets'          => $sheets,
                'items'           => $accDocs,
                'other'           => $accDocsOther,
                'abstract_figure' => $abstractFig,
                'embodiments'     => $embodiments,
                'delivery_method' => $deliveryMethod,
            ],
            'additional_info' => [
                'traditional_knowledge' => $hasTk,
                'tk_details'            => $tkDetails,
                'iksp'                  => $hasIksp,
                'iksp_details'          => $ikspDetails,
            ],
            'technical_summary' => $techSummary,
            'consents'          => ['data_privacy' => $privacyConsent],
        ];

        $lines = [
            '=== INDUSTRIAL DESIGN REGISTRATION REQUEST (IPOPHL FORM 300) ===',
            '1. FILING ATTRIBUTES: ' . implode(', ', $filingAttrs),
            '2. APPLICANT: ' . $appLast . ', ' . $appFirst . ($orgName !== '' ? " ({$orgName})" : '') . " · {$appType} · {$formData['applicant']['entity_size']}",
            '3. DESIGNER(S): ' . ($appIsDesigner ? 'Applicant is also the Designer' : '') . (!empty($designers) ? (($appIsDesigner ? '; Additional: ' : '') . count($designers) . ' designer(s)') : ''),
            '4. CHECKLIST: ' . $sheets['total'] . " total sheet(s) · {$embodiments} embodiment(s) · Delivery: {$deliveryMethod}",
            '5. TRADITIONAL KNOWLEDGE (RA 10055): ' . ($hasTk === 'Yes' ? "Yes — {$tkDetails}" : 'No'),
            '6. IKSP (RA 10055 / NCIP JAO): ' . ($hasIksp === 'Yes' ? "Yes — {$ikspDetails}" : 'No'),
        ];
        if ($techSummary['article_name'] !== '') {
            $lines[] = '7. ARTICLE / LOCARNO CLASS: ' . $techSummary['article_name'] . ($techSummary['locarno_class'] !== '' ? ' (' . $techSummary['locarno_class'] . ')' : '');
        }
        if ($techSummary['visual_features'] !== '') {
            $lines[] = '8. ORNAMENTAL FEATURES: ' . $techSummary['visual_features'];
        }
        if ($techSummary['novelty_stmt'] !== '') {
            $lines[] = '9. STATEMENT OF NOVELTY: ' . $techSummary['novelty_stmt'];
        }

        return [
            'errors'           => $errors,
            'form_data'        => $formData,
            'compiled_text'    => implode("\n", $lines),
            'extra_co_authors' => $extraCoAuthors,
        ];
    }
}
