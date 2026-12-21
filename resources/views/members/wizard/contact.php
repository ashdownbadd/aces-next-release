<?php

declare(strict_types=1);

?>

<form
    method="POST"
    action="/members/create?step=contact">

    <?= $view->csrfField() ?>

    <div class="form-section">

        <?php

        $sectionTitle = 'Contact Information';

        $sectionDescription = 'Enter the member\'s contact details.';

        require __DIR__ . '/../partials/section-header.php';

        ?>

        <div class="form-grid">

            <div class="form-group">

                <label
                    class="form-label"
                    for="mobile_number">

                    Mobile Number

                </label>

                <input
                    id="mobile_number"
                    class="input"
                    type="tel"
                    name="mobile_number"
                    data-type="phone"
                    data-max-length="11"
                    inputmode="numeric"
                    maxlength="11"
                    placeholder="09XXXXXXXXX"
                    autocomplete="tel"
                    required
                    value="<?= htmlspecialchars((string) ($contact['mobile_number'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">

            </div>

            <div class="form-group">

                <label
                    class="form-label"
                    for="telephone_number">

                    Telephone Number

                </label>

                <input
                    id="telephone_number"
                    class="input"
                    type="tel"
                    name="telephone_number"
                    data-type="telephone"
                    data-max-length="10"
                    inputmode="tel"
                    maxlength="16"
                    placeholder="(02) 8123-4567"
                    autocomplete="tel-national"
                    value="<?= htmlspecialchars((string) ($contact['telephone_number'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">

            </div>

            <div class="form-group form-group--full">

                <label
                    class="form-label"
                    for="email_address">

                    Email Address

                </label>

                <input
                    id="email_address"
                    class="input"
                    type="text"
                    name="email_address"
                    data-type="email"
                    inputmode="email"
                    maxlength="254"
                    placeholder="name@example.com"
                    autocomplete="email"
                    value="<?= htmlspecialchars((string) ($contact['email_address'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">

            </div>

        </div>

    </div>

    <?php

    $previousStep = 'personal';
    $submitLabel = 'Next →';

    require __DIR__ . '/../partials/wizard-navigation.php';

    ?>

</form>