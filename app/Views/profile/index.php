<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<?php
$user        = $authUser ?? auth_user();
$permissions = $permissions ?? [];
?>
<div class="page-heading">
    <div>
        <span class="eyebrow">Account</span>
        <h2>My profile</h2>
        <p class="text-muted mb-0">Review your account details and update your password.</p>
    </div>
</div>

<div class="row g-3">
    <div class="col-12 col-lg-5">
        <div class="card app-card h-100">
            <div class="card-body">
                <div class="profile-head">
                    <span class="avatar avatar-lg"><?= esc(initials($user['full_name'] ?? '')) ?></span>
                    <div>
                        <h3 class="h5 mb-1"><?= esc($user['full_name'] ?? '') ?></h3>
                        <div class="text-muted small">@<?= esc($user['username'] ?? '') ?></div>
                    </div>
                </div>

                <dl class="detail-list">
                    <dt>Email</dt>
                    <dd><?= esc($user['email'] ?? '—') ?></dd>

                    <dt>Roles</dt>
                    <dd>
                        <?php foreach (($user['roles'] ?? []) as $role): ?>
                            <span class="badge text-bg-primary-subtle text-primary-emphasis me-1">
                                <?= esc(role_label($role)) ?>
                            </span>
                        <?php endforeach; ?>
                    </dd>

                    <dt>Last sign-in</dt>
                    <dd><?= esc(app_datetime($user['last_login_at'] ?? null)) ?></dd>

                    <dt>Account created</dt>
                    <dd><?= esc(app_datetime($user['created_at'] ?? null)) ?></dd>

                    <dt>Status</dt>
                    <dd><span class="badge text-bg-success">Active</span></dd>
                </dl>
            </div>
        </div>
    </div>

    <div class="col-12 col-lg-7">
        <div class="card app-card mb-3">
            <div class="card-header">
                <span><i class="bi bi-key me-2"></i>Change password</span>
            </div>
            <div class="card-body">
                <form method="post" action="<?= site_url('profile/password') ?>" data-loading novalidate>
                    <?= csrf_field() ?>

                    <div class="mb-3">
                        <label class="form-label" for="current_password">Current password</label>
                        <input type="password" class="form-control" id="current_password"
                               name="current_password" required autocomplete="current-password">
                    </div>

                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label" for="new_password">New password</label>
                            <div class="input-group">
                                <input type="password" class="form-control" id="new_password"
                                       name="new_password" required minlength="12" autocomplete="new-password">
                                <button class="btn btn-outline-secondary" type="button"
                                        data-toggle-password="#new_password" aria-label="Show password">
                                    <i class="bi bi-eye"></i>
                                </button>
                            </div>
                            <div class="form-text">At least 12 characters, including a letter and a number.</div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="confirm_password">Confirm new password</label>
                            <input type="password" class="form-control" id="confirm_password"
                                   name="confirm_password" required autocomplete="new-password">
                        </div>
                    </div>

                    <div class="d-flex justify-content-end mt-4">
                        <button class="btn btn-primary" type="submit">
                            <span class="btn-label"><i class="bi bi-shield-check me-2"></i>Update password</span>
                            <span class="spinner-border spinner-border-sm d-none" role="status" aria-hidden="true"></span>
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <div class="card app-card">
            <div class="card-header">
                <span><i class="bi bi-shield-lock me-2"></i>Effective permissions (<?= esc((string) count($permissions)) ?>)</span>
            </div>
            <div class="card-body">
                <?php if ($permissions === []): ?>
                    <p class="text-muted mb-0">No permissions are assigned to your account.</p>
                <?php else: ?>
                    <div class="permission-cloud">
                        <?php foreach ($permissions as $permission): ?>
                            <code><?= esc($permission) ?></code>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
<?= $this->endSection() ?>
