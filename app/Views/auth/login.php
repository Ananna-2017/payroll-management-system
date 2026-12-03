<?= $this->extend('layouts/auth') ?>

<?= $this->section('content') ?>
<div class="auth-card">
    <div class="auth-brand">
        <span class="brand-mark"><i class="bi bi-wallet2"></i></span>
        <span>
            <span class="brand-name">Payroll</span>
            <span class="brand-sub">Management</span>
        </span>
    </div>

    <h1 class="auth-title">Welcome back</h1>
    <p class="auth-subtitle">Sign in to manage employee payroll securely.</p>

    <?= $this->include('components/flash') ?>

    <form method="post" action="<?= site_url('login') ?>" data-loading novalidate>
        <?= csrf_field() ?>

        <div class="mb-3">
            <label class="form-label" for="login">Username or email</label>
            <div class="input-group input-group-lg">
                <span class="input-group-text"><i class="bi bi-person"></i></span>
                <input type="text" class="form-control" id="login" name="login"
                       value="<?= esc(old('login')) ?>" required autofocus
                       autocomplete="username" placeholder="admin">
            </div>
        </div>

        <div class="mb-3">
            <label class="form-label" for="password">Password</label>
            <div class="input-group input-group-lg">
                <span class="input-group-text"><i class="bi bi-lock"></i></span>
                <input type="password" class="form-control" id="password" name="password"
                       required autocomplete="current-password" placeholder="Your password">
                <button class="btn btn-outline-secondary" type="button"
                        data-toggle-password="#password" aria-label="Show password">
                    <i class="bi bi-eye"></i>
                </button>
            </div>
        </div>

        <button class="btn btn-primary btn-lg w-100" type="submit">
            <span class="btn-label"><i class="bi bi-box-arrow-in-right me-2"></i>Sign in</span>
            <span class="spinner-border spinner-border-sm d-none" role="status" aria-hidden="true"></span>
        </button>
    </form>

    <div class="auth-note">
        <i class="bi bi-shield-lock me-1"></i>
        Payroll data is confidential. Access is logged and monitored.
    </div>
</div>
<?= $this->endSection() ?>
