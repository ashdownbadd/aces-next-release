<?php

declare(strict_types=1);

$escape = static fn (mixed $value): string => htmlspecialchars(
    (string) ($value ?? ''),
    ENT_QUOTES | ENT_SUBSTITUTE,
    'UTF-8'
);

?>

<div class="form-section">

    <?php

    $sectionTitle = 'Beneficiaries';

    $sectionDescription = 'Use Add Beneficiary to save a person to the list below. When you are finished, select Next to continue to the review step.';

    require __DIR__ . '/../partials/section-header.php';

    ?>

    <div class="beneficiary-manager">

        <!-- ========================================================= -->
        <!-- Add Beneficiary -->
        <!-- ========================================================= -->

        <?php
        $editingIndex = isset($_GET['edit'])
            ? (int) $_GET['edit']
            : null;

        $editingBeneficiary = $editingIndex !== null
            ? ($beneficiaries[$editingIndex] ?? null)
            : null;

        $isEditing = $editingBeneficiary !== null;

        $formAction = $isEditing
            ? '/members/beneficiaries/update'
            : '/members/beneficiaries';

        $submitLabel = $isEditing
            ? 'Update Beneficiary'
            : 'Add Beneficiary';
        ?>

        <form
            method="POST"
            action="<?= $escape($formAction) ?>">

    <?= $view->csrfField() ?>

            <?php if ($isEditing): ?>
                <input
                    type="hidden"
                    name="index"
                    value="<?= $editingIndex ?>">
            <?php endif; ?>

            <div class="beneficiary-manager__form">
<div class="form-grid">

                    <div class="form-group">

                        <label
                            class="form-label"
                            for="beneficiary_first_name">

                            First Name

                        </label>

                        <input
                            id="beneficiary_first_name"
                            class="input"
                            type="text"
                            name="first_name"
                            data-type="personName" value="<?= $escape($editingBeneficiary["first_name"] ?? "") ?>" required>

                    </div>

                    <div class="form-group">

                        <label
                            class="form-label"
                            for="beneficiary_middle_name">

                            Middle Name

                        </label>

                        <input
                            id="beneficiary_middle_name"
                            class="input"
                            type="text"
                            name="middle_name"
                            data-type="personName" value="<?= $escape($editingBeneficiary["middle_name"] ?? "") ?>">

                    </div>

                    <div class="form-group">

                        <label
                            class="form-label"
                            for="beneficiary_last_name">

                            Last Name

                        </label>

                        <input
                            id="beneficiary_last_name"
                            class="input"
                            type="text"
                            name="last_name"
                            data-type="personName" value="<?= $escape($editingBeneficiary["last_name"] ?? "") ?>" required>

                    </div>

                    <div class="form-group">

                        <label
                            class="form-label"
                            for="beneficiary_suffix">

                            Suffix

                        </label>

                        <input
                            id="beneficiary_suffix"
                            class="input"
                            type="text"
                            name="suffix"
                            data-type="suffix" value="<?= $escape($editingBeneficiary["suffix"] ?? "") ?>">

                    </div>

                    <div class="form-group">

                        <label
                            class="form-label"
                            for="relationship">

                            Relationship

                        </label>

                        <input
                            id="relationship"
                            class="input"
                            type="text"
                            name="relationship"
                            data-type="title" value="<?= $escape($editingBeneficiary["relationship"] ?? "") ?>" required>

                    </div>

                    <div class="form-group">

                        <label
                            class="form-label"
                            for="beneficiary_birth_date">

                            Birth Date

                        </label>

                        <input
                            id="beneficiary_birth_date"
                            class="input"
                            type="date"
                            name="birth_date" value="<?= $escape($editingBeneficiary["birth_date"] ?? "") ?>">

                    </div>

                </div>

                <div class="form-actions">

                    <button
                        type="submit"
                        class="btn btn--secondary">

                        <?= $escape($submitLabel) ?>

                    </button>
                    <?php if ($isEditing): ?>
                        <a
                            href="/members/create?step=beneficiaries"
                            class="btn btn--ghost">
                            Cancel
                        </a>
                    <?php endif; ?>


                </div>

            </div>

        </form>

        <hr>

        <!-- ========================================================= -->
        <!-- Beneficiary List -->
        <!-- ========================================================= -->

        <div class="beneficiary-manager__list">

            <h3>

                Beneficiary List

            </h3>

            <?php if (empty($beneficiaries)): ?>

                <div class="beneficiary-manager__empty">

                    No beneficiaries added.

                </div>

            <?php else: ?>

                <?php foreach ($beneficiaries as $index => $beneficiary): ?>

                    <div class="beneficiary-card">

                        <div class="beneficiary-card__content">

                            <strong>

                                <?= $escape(trim(implode(' ', array_filter([
                                    (string) ($beneficiary['first_name'] ?? ''),
                                    (string) ($beneficiary['middle_name'] ?? ''),
                                    (string) ($beneficiary['last_name'] ?? ''),
                                    (string) ($beneficiary['suffix'] ?? ''),
                                ])))) ?>

                            </strong>

                            <div>

                                <?= $escape($beneficiary['relationship'] ?? '') ?>

                            </div>

                        </div>

                        <div class="beneficiary-card__actions">

                            <a


                                href="/members/create?step=beneficiaries&edit=<?= (int) $index ?>"


                                class="btn btn--secondary btn--sm">


                                Edit


                            </a>



                            <form
                                method="POST"
                                action="/members/beneficiaries/delete">

    <?= $view->csrfField() ?>

                                <input
                                    type="hidden"
                                    name="index"
                                    value="<?= $index ?>">

                                <button
                                    type="submit"
                                    class="btn btn--danger btn--sm">

                                    Remove

                                </button>

                            </form>

                        </div>

                    </div>

                <?php endforeach; ?>

            <?php endif; ?>

        </div>

        <!-- ========================================================= -->
        <!-- Wizard Navigation -->
        <!-- ========================================================= -->

        <form
            method="POST"
            action="/members/create?step=beneficiaries">

    <?= $view->csrfField() ?>

            <?php

            $previousStep = 'education';
            $submitLabel = 'Next →';

            require __DIR__ . '/../partials/wizard-navigation.php';

            ?>

        </form>

    </div>

</div>