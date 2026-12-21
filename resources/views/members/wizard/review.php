<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Helper Variables
|--------------------------------------------------------------------------
*/

$escape = static fn (mixed $value): string => htmlspecialchars(
    (string) ($value ?? ''),
    ENT_QUOTES | ENT_SUBSTITUTE,
    'UTF-8'
);

$fullName = trim(
    implode(
        ' ',
        array_filter([
            $personal['first_name'] ?? '',
            $personal['middle_name'] ?? '',
            $personal['last_name'] ?? '',
            $personal['suffix'] ?? '',
        ])
    )
);

$addressText = trim(
    implode(
        ', ',
        array_filter([
            $address['house_number'] ?? '',
            $address['street'] ?? '',
            $address['barangay'] ?? '',
            $address['city'] ?? '',
            $address['province'] ?? '',
            $address['zip_code'] ?? '',
        ])
    )
);

$formatDate = static function (?string $date): string {

    if (empty($date)) {
        return '—';
    }

    return date(
        'F j, Y',
        strtotime($date)
    );
};

$formatMoney = static function ($amount): string {

    if (
        $amount === null ||
        $amount === ''
    ) {
        return '—';
    }

    return '₱' . number_format(
        (float) $amount,
        2
    );
};

$humanize = static function (?string $value): string {

    if (empty($value)) {
        return '—';
    }

    return ucwords(
        str_replace(
            '_',
            ' ',
            $value
        )
    );
};

?>

<form
    method="POST"
    action="/members/register"
    data-registration-form>

    <?= $view->csrfField() ?>

    <input
        type="hidden"
        name="registration_token"
        value="<?= $escape(bin2hex(random_bytes(32))) ?>">

    <div class="form-section">

        <?php

        $sectionTitle = 'Registration Summary';

        $sectionDescription = 'Review all information before registering this member.';

        require __DIR__ . '/../partials/section-header.php';

        ?>

        <div class="summary">

            <!-- ========================================================= -->
            <!-- Membership -->
            <!-- ========================================================= -->

            <section class="summary__section">

                <div class="summary__header">

                    <h3 class="summary__title">

                        Membership

                    </h3>

                    <a
                        href="/members/create?step=membership"
                        class="summary__edit">

                        Edit

                    </a>

                </div>

                <div class="summary__body">

                    <div class="summary__list">

                        <div class="summary__row">

                            <div class="summary__label">

                                Membership Type

                            </div>

                            <div class="summary__value">

                                <?= $escape(
                                    ucfirst(
                                        $membership['membership_type']
                                            ?? '—'
                                    )
                                ) ?>

                            </div>

                        </div>

                        <div class="summary__row">

                            <div class="summary__label">

                                Membership Date

                            </div>

                            <div class="summary__value">

                                <?= $escape(
                                    $formatDate(
                                        $membership['membership_date'] ?? null
                                    )
                                ) ?>

                            </div>

                        </div>

                    </div>

                </div>

            </section>

            <!-- ========================================================= -->
            <!-- Personal -->
            <!-- ========================================================= -->

            <section class="summary__section">

                <div class="summary__header">

                    <h3 class="summary__title">

                        Personal Information

                    </h3>

                    <a
                        href="/members/create?step=personal"
                        class="summary__edit">

                        Edit

                    </a>

                </div>

                <div class="summary__body">

                    <div class="summary__list">

                        <div class="summary__row">

                            <div class="summary__label">

                                Full Name

                            </div>

                            <div class="summary__value">

                                <?= $escape(
                                    $fullName !== ''
                                        ? $fullName
                                        : '—'
                                ) ?>

                            </div>

                        </div>
                        <div class="summary__row">

                            <div class="summary__label">

                                Birth Date

                            </div>

                            <div class="summary__value">

                                <?= $escape(
                                    $formatDate(
                                        $personal['birth_date'] ?? null
                                    )
                                ) ?>

                            </div>

                        </div>

                        <div class="summary__row">

                            <div class="summary__label">

                                Birth Place

                            </div>

                            <div class="summary__value">

                                <?= $escape(
                                    $personal['birth_place']
                                        ?? '—'
                                ) ?>

                            </div>

                        </div>

                        <div class="summary__row">

                            <div class="summary__label">

                                Sex

                            </div>

                            <div class="summary__value">

                                <?= $escape(
                                    ucfirst(
                                        $personal['sex']
                                            ?? '—'
                                    )
                                ) ?>

                            </div>

                        </div>

                        <div class="summary__row">

                            <div class="summary__label">

                                Civil Status

                            </div>

                            <div class="summary__value">

                                <?= $escape(
                                    ucfirst(
                                        $personal['civil_status']
                                            ?? '—'
                                    )
                                ) ?>

                            </div>

                        </div>


                    </div>

                </div>

            </section>

            <!-- ========================================================= -->
            <!-- Contact -->
            <!-- ========================================================= -->

            <section class="summary__section">

                <div class="summary__header">

                    <h3 class="summary__title">

                        Contact Information

                    </h3>

                    <a
                        href="/members/create?step=contact"
                        class="summary__edit">

                        Edit

                    </a>

                </div>

                <div class="summary__body">

                    <div class="summary__list">

                        <div class="summary__row">

                            <div class="summary__label">

                                Mobile Number

                            </div>

                            <div class="summary__value">

                                <?= $escape(
                                    $contact['mobile_number']
                                        ?? '—'
                                ) ?>

                            </div>

                        </div>

                        <div class="summary__row">

                            <div class="summary__label">

                                Telephone Number

                            </div>

                            <div class="summary__value">

                                <?= $escape(
                                    $contact['telephone_number']
                                        ?? '—'
                                ) ?>

                            </div>

                        </div>

                        <div class="summary__row">

                            <div class="summary__label">

                                Email Address

                            </div>

                            <div class="summary__value">

                                <?= $escape(
                                    $contact['email_address']
                                        ?? '—'
                                ) ?>

                            </div>

                        </div>

                    </div>

                </div>

            </section>

            <!-- ========================================================= -->
            <!-- Address -->
            <!-- ========================================================= -->

            <section class="summary__section">

                <div class="summary__header">

                    <h3 class="summary__title">

                        Residential Address

                    </h3>

                    <a
                        href="/members/create?step=address"
                        class="summary__edit">

                        Edit

                    </a>

                </div>

                <div class="summary__body">

                    <div class="summary__list">

                        <div class="summary__row">

                            <div class="summary__label">

                                Complete Address

                            </div>

                            <div class="summary__value">

                                <?= $escape(
                                    $addressText !== ''
                                        ? $addressText
                                        : '—'
                                ) ?>

                            </div>

                        </div>

                    </div>

                </div>

            </section>

            <!-- ========================================================= -->
            <!-- Livelihood -->
            <!-- ========================================================= -->

            <section class="summary__section">

                <div class="summary__header">

                    <h3 class="summary__title">

                        Livelihood Information

                    </h3>

                    <a
                        href="/members/create?step=livelihood"
                        class="summary__edit">

                        Edit

                    </a>

                </div>

                <div class="summary__body">

                    <div class="summary__list">

                        <div class="summary__row">

                            <div class="summary__label">

                                Employment Status

                            </div>

                            <div class="summary__value">

                                <?= $escape(
                                    $humanize(
                                        $livelihood['employment_status'] ?? null
                                    )
                                ) ?>

                            </div>

                        </div>

                        <div class="summary__row">

                            <div class="summary__label">

                                Occupation

                            </div>

                            <div class="summary__value">

                                <?= $escape(
                                    $livelihood['occupation']
                                        ?? '—'
                                ) ?>

                            </div>

                        </div>

                        <div class="summary__row">

                            <div class="summary__label">

                                Employer

                            </div>

                            <div class="summary__value">

                                <?= $escape(
                                    $livelihood['employer']
                                        ?? '—'
                                ) ?>

                            </div>

                        </div>

                        <div class="summary__row">

                            <div class="summary__label">

                                Monthly Income

                            </div>

                            <div class="summary__value">

                                <?php
                                $monthlyIncome = $livelihood['monthly_income'] ?? null;
                                ?>

                                <?= $monthlyIncome !== null && $monthlyIncome !== ''
                                    ? '₱' . number_format(
                                        (float) $monthlyIncome,
                                        2,
                                    )
                                    : '—'
                                ?>

                            </div>

                        </div>

                    </div>

                </div>

            </section>

            <!-- ========================================================= -->
            <!-- Education -->
            <!-- ========================================================= -->

            <section class="summary__section">

                <div class="summary__header">

                    <h3 class="summary__title">

                        Education

                    </h3>

                    <a
                        href="/members/create?step=education"
                        class="summary__edit">

                        Edit

                    </a>

                </div>

                <div class="summary__body">

                    <div class="summary__list">

                        <div class="summary__row">

                            <div class="summary__label">

                                Highest Educational Attainment

                            </div>

                            <div class="summary__value">

                                <?= $escape(
                                    $humanize(
                                        $education['highest_educational_attainment'] ?? null
                                    )
                                ) ?>

                            </div>

                        </div>

                        <div class="summary__row">

                            <div class="summary__label">

                                School Attended

                            </div>

                            <div class="summary__value">

                                <?= $escape(
                                    $education['school_name']
                                        ?? '—'
                                ) ?>

                            </div>

                        </div>

                        <div class="summary__row">

                            <div class="summary__label">

                                Graduation Year

                            </div>

                            <div class="summary__value">

                                <?= $escape(
                                    $education['graduation_year']
                                        ?? '—'
                                ) ?>

                            </div>

                        </div>

                    </div>

                </div>

            </section>

            <!-- ========================================================= -->
            <!-- Beneficiaries -->
            <!-- ========================================================= -->

            <section class="summary__section">

                <div class="summary__header">

                    <h3 class="summary__title">

                        Beneficiaries

                    </h3>

                    <a
                        href="/members/create?step=beneficiaries"
                        class="summary__edit">

                        Edit

                    </a>

                </div>

                <div class="summary__body">

                    <?php if (empty($beneficiaries)): ?>

                        <div class="summary__list">

                            <div class="summary__row">

                                <div class="summary__label">

                                    Beneficiaries

                                </div>

                                <div class="summary__value">

                                    None added

                                </div>

                            </div>

                        </div>

                    <?php else: ?>

                        <div class="summary__list">

                            <?php foreach ($beneficiaries as $beneficiary): ?>

                                <?php

                                $beneficiaryName = trim(
                                    implode(
                                        ' ',
                                        array_filter([
                                            $beneficiary['first_name'] ?? '',
                                            $beneficiary['middle_name'] ?? '',
                                            $beneficiary['last_name'] ?? '',
                                            $beneficiary['suffix'] ?? '',
                                        ])
                                    )
                                );

                                ?>

                                <div class="summary__row">

                                    <div class="summary__label">

                                        <?= $escape(
                                            $beneficiary['relationship']
                                                ?? 'Beneficiary'
                                        ) ?>

                                    </div>

                                    <div class="summary__value">

                                        <?= $escape(
                                            $beneficiaryName !== ''
                                                ? $beneficiaryName
                                                : '—'
                                        ) ?>

                                    </div>

                                </div>

                            <?php endforeach; ?>

                        </div>

                    <?php endif; ?>

                </div>

            </section>

        </div>

        <?php

        $previousStep = 'beneficiaries';
        $submitLabel = $isEditing ? 'Update Member' : 'Register Member';

        require __DIR__ . '/../partials/wizard-navigation.php';

        ?>

    </div>

    <?php

    /*
    |--------------------------------------------------------------------------
    | Hidden Registration Data
    |--------------------------------------------------------------------------
    |
    | The Review page is the final submission point. Since the previous
    | wizard steps have already stored everything in the session, these
    | hidden fields simply identify that this is the final registration
    | request.
    |
    */

    ?>

    <input
        type="hidden"
        name="step"
        value="review">



</form>

<?php

/*
|--------------------------------------------------------------------------
| Future Notes
|--------------------------------------------------------------------------
|
| This page intentionally contains NO database logic.
|
| Submission Flow:
|
| Review
|     ↓
| POST /members/register
|     ↓
| MembersController::register()
|     ↓
| MemberService::create()
|     ↓
| MemberRepository::create()
|
| The Review page only displays the collected session data.
|
*/