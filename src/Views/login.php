<?php
// src/Views/login.php
/**
 * @var string $error (optional)
 * @var string $captchaField (optional) Spam-Schutz-Abfrage der kontoweiten
 *      Bremse (Audit M7, AuthController::loginSubmit()) - nur nach gehäuften
 *      Fehlversuchen gegen dasselbe Konto
 * @var string $kennung (optional) Vorbelegung nach der Bremse
 */
?>
<div class="card" style="max-width: 400px; margin: 4rem auto;">
    <h2 class="text-center">Admin Login</h2>

    <?php if (isset($_GET['success']) && $_GET['success'] === 'password_reset'): ?>
        <div style="background-color: var(--success-soft-bg); color: var(--success-fg); padding: 1rem; border-radius: 4px; margin-bottom: 1rem;">
            <?= htmlspecialchars(App\I18n\Translator::t('auth.password_reset_success')) ?>
        </div>
    <?php endif; ?>

    <?php if (($_GET['success'] ?? '') === 'password_changed'): ?>
        <div style="background-color: var(--success-soft-bg); color: var(--success-fg); padding: 1rem; border-radius: 4px; margin-bottom: 1rem;">
            Passwort geändert. Bitte melden Sie sich neu an &ndash; alle bisherigen Sitzungen wurden beendet.
        </div>
    <?php endif; ?>

    <?php if (($_GET['success'] ?? '') === 'setup_completed'): ?>
        <div style="background-color: var(--success-soft-bg); color: var(--success-fg); padding: 1rem; border-radius: 4px; margin-bottom: 1rem;">
            Die Ersteinrichtung ist abgeschlossen. Bitte melden Sie sich mit ADMIN_USERNAME oder ADMIN_EMAIL und ADMIN_PASSWORD an; danach richten Sie die Zwei-Faktor-Authentifizierung ein.
        </div>
    <?php endif; ?>

    <?php if (($_GET['success'] ?? '') === 'unlocked'): ?>
        <div style="background-color: var(--success-soft-bg); color: var(--success-fg); padding: 1rem; border-radius: 4px; margin-bottom: 1rem;">
            <?= htmlspecialchars(App\I18n\Translator::t('auth.login_unlocked')) ?>
        </div>
    <?php endif; ?>

    <?php if (isset($_GET['success']) && $_GET['success'] === 'email_verified'): ?>
        <div style="background-color: var(--success-soft-bg); color: var(--success-fg); padding: 1rem; border-radius: 4px; margin-bottom: 1rem;">
            <?= htmlspecialchars(App\I18n\Translator::t('auth.email_verified_success')) ?>
        </div>
    <?php endif; ?>

    <?php // Deaktiviertes Konto (#358). Kein Enumerationsrisiko: Die Meldung
          // haengt am URL-Marker, den checkAuth() nach einer beendeten Sitzung
          // setzt - nicht an einer Eingabe im Anmeldeformular. ?>
    <?php if (($_GET['error'] ?? '') === 'account_deactivated'): ?>
        <div style="background-color: var(--danger-soft-bg); color: var(--danger-fg); padding: 1rem; border-radius: 4px; margin-bottom: 1rem;">
            <?= htmlspecialchars(App\I18n\Translator::t('auth.account_deactivated')) ?>
        </div>
    <?php endif; ?>

    <?php if (isset($error)): ?>
        <div style="background-color: var(--danger-soft-bg); color: var(--danger-fg); padding: 1rem; border-radius: 4px; margin-bottom: 1rem;">
            <?= htmlspecialchars($error) ?>
        </div>
    <?php endif; ?>

    <form action="/login" method="POST">
        <input type="hidden" name="csrf_token" value="<?= App\Router::generateCsrfToken() ?>">

        <?php // Kein type="email" mehr (#348): Der Browser wiese einen
              // Benutzernamen als ungueltig ab, bevor das Formular ueberhaupt
              // abgeht. Die Kennung darf beides sein. ?>
        <div class="form-group">
            <label for="kennung"><?= htmlspecialchars(App\I18n\Translator::t('auth.identifier_label')) ?></label>
            <input type="text" id="kennung" name="kennung" class="form-control" required autofocus
                   autocomplete="username" maxlength="100" autocapitalize="none" spellcheck="false"
                   value="<?= htmlspecialchars((string)($kennung ?? '')) ?>">
        </div>

        <div class="form-group">
            <div style="display: flex; justify-content: space-between; align-items: center;">
                <label for="password"><?= htmlspecialchars(App\I18n\Translator::t('auth.password_label')) ?></label>
                <a href="/forgot-password" style="font-size: 0.85rem; color: var(--primary-fg);"><?= htmlspecialchars(App\I18n\Translator::t('auth.forgot_password_link')) ?></a>
            </div>
            <input type="password" id="password" name="password" class="form-control" required>
        </div>

        <?php if (!empty($captchaField)): ?>
            <?php // Markiert, dass die Abfrage angezeigt war - dann ist eine
                  // fehlende Lösung ein Fehler und kein erster Kontakt. ?>
            <input type="hidden" name="login_captcha" value="1">
            <?= $captchaField /* HTML aus Captcha::renderField(), dort escaped */ ?>
        <?php endif; ?>

        <button type="submit" class="btn" style="width: 100%"><?= htmlspecialchars(App\I18n\Translator::t('auth.login_button')) ?></button>
    </form>

    <?php if (\App\Controllers\EntraSsoController::isConfigured()): ?>
        <div style="text-align: center; margin-top: 1rem;">
            <a href="/auth/entra" class="btn btn-secondary" style="width: 100%; display: block; box-sizing: border-box;">
                <?= htmlspecialchars(\App\Controllers\EntraSsoController::isGenericMode()
                    ? App\I18n\Translator::t('auth.sso_login_button', ['provider' => \App\Controllers\EntraSsoController::providerLabel()])
                    : App\I18n\Translator::t('auth.entra_login_button')) ?>
            </a>
        </div>
    <?php endif; ?>

    <?php if (($settings['registration_enabled'] ?? '0') === '1'): ?>
        <p class="text-center" style="margin-top: 1.5rem; font-size: 0.9rem;">
            <a href="/register" style="color: var(--primary-fg);"><?= htmlspecialchars(App\I18n\Translator::t('auth.register_link')) ?></a>
        </p>
    <?php endif; ?>
</div>
