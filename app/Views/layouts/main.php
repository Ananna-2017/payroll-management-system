<?php
/**
 * Authenticated admin layout.
 *
 * @var string $title
 * @var array<string, mixed>|null $authUser
 */
$user = $authUser ?? auth_user();
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?= csrf_hash() ?>">
    <title><?= esc($title ?? 'Payroll') ?> · <?= esc(company_setting('company_name')) ?></title>
    <link rel="stylesheet" href="<?= base_url('assets/vendor/bootstrap/bootstrap.min.css') ?>">
    <link rel="stylesheet" href="<?= base_url('assets/vendor/bootstrap-icons/bootstrap-icons.min.css') ?>">
    <link rel="stylesheet" href="<?= base_url('assets/css/app.css') ?>">
</head>
<body>
<a class="skip-link" href="#main-content">Skip to main content</a>
<div class="app-shell">
    <?= $this->include('components/sidebar') ?>

    <div class="app-main">
        <header class="topbar">
            <button class="btn btn-light topbar-toggle d-lg-none" type="button"
                    data-bs-toggle="offcanvas" data-bs-target="#sidebar"
                    aria-controls="sidebar" aria-label="Open navigation">
                <i class="bi bi-list"></i>
            </button>

            <div class="topbar-title">
                <h1><?= esc($title ?? '') ?></h1>
                <p><?= esc(company_setting('company_name')) ?></p>
            </div>

            <div class="topbar-actions">
                <span class="badge text-bg-light d-none d-md-inline-flex">
                    <i class="bi bi-calendar3 me-1"></i><?= esc(now_local()->format('D, d M Y')) ?>
                </span>

                <div class="dropdown">
                    <button class="btn user-chip dropdown-toggle" type="button"
                            data-bs-toggle="dropdown" aria-expanded="false">
                        <span class="avatar"><?= esc(initials($user['full_name'] ?? '')) ?></span>
                        <span class="user-chip-text d-none d-sm-block">
                            <span class="user-chip-name"><?= esc($user['full_name'] ?? 'User') ?></span>
                            <span class="user-chip-role"><?= esc(role_label($user['roles'][0] ?? 'user')) ?></span>
                        </span>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                        <li>
                            <a class="dropdown-item" href="<?= site_url('profile') ?>">
                                <i class="bi bi-person me-2"></i>My profile
                            </a>
                        </li>
                        <li><hr class="dropdown-divider"></li>
                        <li>
                            <form method="post" action="<?= site_url('logout') ?>" data-loading>
                                <?= csrf_field() ?>
                                <button class="dropdown-item text-danger" type="submit">
                                    <i class="bi bi-box-arrow-right me-2"></i>Sign out
                                </button>
                            </form>
                        </li>
                    </ul>
                </div>
            </div>
        </header>

        <main class="app-content" id="main-content" tabindex="-1">
            <?= $this->include('components/flash') ?>
            <?= $this->renderSection('content') ?>
        </main>

        <footer class="app-footer">
            <span><?= esc(company_setting('company_name')) ?></span>
            <span class="text-muted">
                Payroll MVP · <?= esc(ENVIRONMENT) ?> · <?= esc(company_setting('timezone')) ?>
            </span>
        </footer>
    </div>
</div>

<script src="<?= base_url('assets/vendor/jquery/jquery.min.js') ?>"></script>
<script src="<?= base_url('assets/vendor/bootstrap/bootstrap.bundle.min.js') ?>"></script>
<script src="<?= base_url('assets/js/app.js') ?>"></script>
</body>
</html>
