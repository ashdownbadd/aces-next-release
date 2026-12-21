<div class="page-header">

    <div>

        <h1 class="page-header__title">

            <?= htmlspecialchars((string) ($title ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>

        </h1>

        <?php if (! empty($description)) : ?>

            <p class="page-header__description">

                <?= htmlspecialchars((string) ($description ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>

            </p>

        <?php endif; ?>

    </div>

</div>