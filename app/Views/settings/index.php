<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<?php
$errors = session('errors') ?? [];
$invalid = static fn (string $field): string => isset($errors[$field]) ? ' is-invalid' : '';
$value = static fn (string $field): string => (string) old($field, $settings[$field] ?? '');
?>
<div class="page-heading">
    <div>
        <span class="eyebrow">Administration</span>
        <h2>Company settings</h2>
        <p class="text-muted mb-0">
            Company name and contact details appear on payslips, PDFs and page headers.
            Changes are written to the append-only audit log.
        </p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a class="btn btn-outline-secondary" href="<?= site_url('audit-logs') ?>">
            <i class="bi bi-shield-check me-2"></i>Audit logs
        </a>
    </div>
</div>

<div class="alert alert-info d-flex align-items-start gap-2">
    <i class="bi bi-info-circle mt-1"></i>
    <div class="small">
        This is a single-tenant payroll installation. Currency and application timezone are
        controlled by deployment configuration; the values here are used for display and
        payslip headers. The application timezone is <strong><?= esc($applicationZone) ?></strong>.
    </div>
</div>

<div class="card app-card">
    <div class="card-body">
        <form method="post" action="<?= site_url('company-settings') ?>" data-loading novalidate>
            <?= csrf_field() ?>

            <div class="row g-3">
                <div class="col-12 col-md-8">
                    <label class="form-label" for="company_name">Company name <span class="text-danger">*</span></label>
                    <input type="text" class="form-control<?= $invalid('company_name') ?>" id="company_name"
                           name="company_name" maxlength="150" required
                           value="<?= esc($value('company_name')) ?>">
                    <?php if (isset($errors['company_name'])): ?>
                        <div class="invalid-feedback"><?= esc($errors['company_name']) ?></div>
                    <?php endif; ?>
                </div>

                <div class="col-12 col-md-4">
                    <label class="form-label" for="currency_code">Currency</label>
                    <select class="form-select<?= $invalid('currency_code') ?>" id="currency_code" name="currency_code">
                        <?php foreach ($currencies as $code => $label): ?>
                            <option value="<?= esc((string) $code, 'attr') ?>"
                                <?= $value('currency_code') === (string) $code ? 'selected' : '' ?>>
                                <?= esc((string) $label) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?php if (isset($errors['currency_code'])): ?>
                        <div class="invalid-feedback"><?= esc($errors['currency_code']) ?></div>
                    <?php endif; ?>
                    <div class="form-text">The MVP supports BDT only.</div>
                </div>

                <div class="col-12 col-md-6">
                    <label class="form-label" for="email">Email</label>
                    <input type="email" class="form-control<?= $invalid('email') ?>" id="email"
                           name="email" maxlength="150" value="<?= esc($value('email')) ?>">
                    <?php if (isset($errors['email'])): ?>
                        <div class="invalid-feedback"><?= esc($errors['email']) ?></div>
                    <?php endif; ?>
                </div>

                <div class="col-12 col-md-6">
                    <label class="form-label" for="phone">Phone</label>
                    <input type="text" class="form-control<?= $invalid('phone') ?>" id="phone"
                           name="phone" maxlength="40" value="<?= esc($value('phone')) ?>">
                    <?php if (isset($errors['phone'])): ?>
                        <div class="invalid-feedback"><?= esc($errors['phone']) ?></div>
                    <?php endif; ?>
                </div>

                <div class="col-12">
                    <label class="form-label" for="address">Address</label>
                    <textarea class="form-control<?= $invalid('address') ?>" id="address" name="address"
                              rows="3" maxlength="2000"><?= esc($value('address')) ?></textarea>
                    <?php if (isset($errors['address'])): ?>
                        <div class="invalid-feedback"><?= esc($errors['address']) ?></div>
                    <?php endif; ?>
                    <div class="form-text">Printed below the company name on payslips.</div>
                </div>

                <div class="col-12 col-md-6">
                    <label class="form-label" for="timezone">Display timezone</label>
                    <select class="form-select<?= $invalid('timezone') ?>" id="timezone" name="timezone">
                        <?php foreach ($timezones as $timezone): ?>
                            <option value="<?= esc((string) $timezone, 'attr') ?>"
                                <?= $value('timezone') === (string) $timezone ? 'selected' : '' ?>>
                                <?= esc((string) $timezone) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?php if (isset($errors['timezone'])): ?>
                        <div class="invalid-feedback"><?= esc($errors['timezone']) ?></div>
                    <?php endif; ?>
                    <div class="form-text">Display label only; the application timezone comes from deployment config.</div>
                </div>

                <div class="col-12 col-md-6">
                    <label class="form-label" for="payroll_day_policy">Payroll day policy</label>
                    <select class="form-select<?= $invalid('payroll_day_policy') ?>" id="payroll_day_policy"
                            name="payroll_day_policy">
                        <?php foreach ($policies as $policy => $label): ?>
                            <option value="<?= esc((string) $policy, 'attr') ?>"
                                <?= $value('payroll_day_policy') === (string) $policy ? 'selected' : '' ?>>
                                <?= esc((string) $label) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?php if (isset($errors['payroll_day_policy'])): ?>
                        <div class="invalid-feedback"><?= esc($errors['payroll_day_policy']) ?></div>
                    <?php endif; ?>
                    <div class="form-text">Controls how period days are counted by the payroll engine.</div>
                </div>
            </div>

            <div class="d-flex justify-content-end gap-2 mt-4">
                <a class="btn btn-outline-secondary" href="<?= site_url('dashboard') ?>">Cancel</a>
                <button class="btn btn-primary" type="submit">
                    <span class="btn-label"><i class="bi bi-check2 me-2"></i>Save settings</span>
                    <span class="spinner-border spinner-border-sm d-none" role="status" aria-hidden="true"></span>
                </button>
            </div>
        </form>
    </div>
</div>
<?= $this->endSection() ?>
