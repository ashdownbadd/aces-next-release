<?php

declare(strict_types=1);

?>

<form
    method="POST"
    action="/members/create?step=address">

    <?= $view->csrfField() ?>

    <div class="form-section">

        <?php

        $sectionTitle = 'Address Information';

        $sectionDescription = 'Enter the member\'s residential address.';

        require __DIR__ . '/../partials/section-header.php';

        ?>

        <div class="form-grid">

            <div class="form-group">

                <label
                    class="form-label"
                    for="house_number">

                    House No.

                </label>

                <input
                    id="house_number"
                    class="input"
                    type="text"
                    name="house_number"
                    data-type="title"
                    autocomplete="address-line1"
                    maxlength="100"
                    value="<?= htmlspecialchars((string) ($address['house_number'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">

            </div>

            <div class="form-group">

                <label
                    class="form-label"
                    for="street">

                    Street

                </label>

                <input
                    id="street"
                    class="input"
                    type="text"
                    name="street"
                    data-type="title"
                    maxlength="150"
                    autocomplete="address-line2"
                    value="<?= htmlspecialchars((string) ($address['street'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">

            </div>

            <div class="form-group">

                <label
                    class="form-label"
                    for="barangay">

                    Barangay

                </label>

                <input
                    id="barangay"
                    class="input"
                    type="text"
                    name="barangay"
                    data-type="title"
                    maxlength="100"
                    value="<?= htmlspecialchars((string) ($address['barangay'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">

            </div>

            <div class="form-group">

                <label
                    class="form-label"
                    for="city">

                    City / Municipality

                </label>

                <input
                    id="city"
                    class="input"
                    type="text"
                    name="city"
                    data-type="title"
                    required
                    maxlength="100"
                    autocomplete="address-level2"
                    value="<?= htmlspecialchars((string) ($address['city'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">

            </div>

            <div class="form-group">

                <label
                    class="form-label"
                    for="province">

                    Province

                </label>

                <input
                    id="province"
                    class="input"
                    type="text"
                    name="province"
                    data-type="title"
                    maxlength="100"
                    autocomplete="address-level1"
                    value="<?= htmlspecialchars((string) ($address['province'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">

            </div>

            <div class="form-group">

                <label
                    class="form-label"
                    for="zip_code">

                    ZIP Code

                </label>

                <input
                    id="zip_code"
                    class="input"
                    type="text"
                    name="zip_code"
                    data-type="zip"
                    data-max-length="4"
                    inputmode="numeric"
                    maxlength="4"
                    autocomplete="postal-code"
                    value="<?= htmlspecialchars((string) ($address['zip_code'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">

            </div>

        </div>

    </div>

    <?php

    $previousStep = 'contact';
    $submitLabel = 'Next →';

    require __DIR__ . '/../partials/wizard-navigation.php';

    ?>

</form>