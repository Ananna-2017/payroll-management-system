<?= $this->extend('layouts/auth') ?>

<?= $this->section('content') ?>
<div class="auth-card text-center">
    <div class="denied-icon"><i class="bi bi-shield-lock"></i></div>
    <span class="badge text-bg-danger-subtle text-danger-emphasis mb-2">403 · Permission denied</span>
    <h1 class="auth-title">Access restricted</h1>
    <p class="auth-subtitle">
        Your account does not have permission to view this page.
        Contact an administrator if you believe this is a mistake.
    </p>

    <?php if (! empty($permission)): ?>
        <p class="text-muted small">Required permission: <code><?= esc($permission) ?></code></p>
    <?php endif; ?>

    <a class="btn btn-primary" href="<?= site_url('dashboard') ?>">
        <i class="bi bi-arrow-left me-2"></i>Back to dashboard
    </a>
</div>
<?= $this->endSection() ?>
