<?php
declare(strict_types=1);

/**
 * Records one row per changed field. Old/new values are clamped to the
 * column length so long addresses never break the history insert.
 */
function record_changes(
    ?int $accountId,
    string $email,
    ?int $recordId,
    array $old,
    array $new,
    array $labels,
    string $editedBy,
    ?int $adminId = null
): void {
    foreach ($labels as $field => $label) {
        $before = trim((string) ($old[$field] ?? ''));
        $after = trim((string) ($new[$field] ?? ''));
        if ($before === $after) {
            continue;
        }

        db_run(
            'INSERT INTO edit_history
                (account_id, email, record_id, field_label, old_value, new_value, edited_by, admin_id, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())',
            [
                $accountId,
                $email,
                $recordId,
                mb_substr($label, 0, 100),
                $before === '' ? null : mb_substr($before, 0, 255),
                $after === '' ? null : mb_substr($after, 0, 255),
                $editedBy,
                $adminId,
            ]
        );
    }
}

function log_activity(?int $adminId, string $action, ?int $alumniId = null): void
{
    db_run(
        'INSERT INTO activity_logs (admin_id, action, alumni_id, created_at) VALUES (?, ?, ?, NOW())',
        [$adminId, mb_substr($action, 0, 255), $alumniId]
    );
}

function personal_field_labels(): array
{
    return [
        'last_name'      => 'Last Name',
        'first_name'     => 'First Name',
        'middle_name'    => 'Middle Name',
        'suffix'         => 'Suffix',
        'gender'         => 'Gender',
        'civil_status'   => 'Civil Status',
        'date_of_birth'  => 'Date of Birth',
        'street_address' => 'Street Address / Barangay',
        'city_name'      => 'City / Municipality',
        'state_name'     => 'State / Province / Region',
        'zip_code'       => 'ZIP / Postal Code',
        'country_name'   => 'Country',
        'contact_number' => 'Contact Number',
    ];
}

function education_field_labels(): array
{
    return [
        'school_id'         => 'School ID',
        'education_level'   => 'Education Level',
        'grade_level'       => 'Grade Level',
        'strand'            => 'Strand',
        'course'            => 'Course',
        'year_graduated'    => 'Year Graduated',
        'graduation_period' => 'Graduation Period',
    ];
}

function employment_field_labels(): array
{
    return [
        'employment_status' => 'Employment Status',
        'job_title'         => 'Job Title',
        'employer_name'     => 'Employer Name',
    ];
}
