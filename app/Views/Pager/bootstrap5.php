<?php

use CodeIgniter\Pager\PagerRenderer;

/**
 * Bootstrap 5 pagination.
 *
 * @var PagerRenderer $pager
 */
$pager->setSurroundCount(2);
?>
<?php if ($pager->getPageCount() > 1) : ?>
<nav aria-label="<?= lang('Pager.pageNavigation') ?>">
    <ul class="pagination pagination-sm mb-0">
        <li class="page-item<?= $pager->hasPrevious() ? '' : ' disabled' ?>">
            <a class="page-link" href="<?= $pager->hasPrevious() ? $pager->getPrevious() : '#' ?>"
               aria-label="<?= lang('Pager.previous') ?>"<?= $pager->hasPrevious() ? '' : ' tabindex="-1" aria-disabled="true"' ?>>
                &laquo;
            </a>
        </li>

        <?php foreach ($pager->links() as $link) : ?>
            <li class="page-item<?= $link['active'] ? ' active' : '' ?>">
                <a class="page-link" href="<?= $link['uri'] ?>"<?= $link['active'] ? ' aria-current="page"' : '' ?>>
                    <?= $link['title'] ?>
                </a>
            </li>
        <?php endforeach; ?>

        <li class="page-item<?= $pager->hasNext() ? '' : ' disabled' ?>">
            <a class="page-link" href="<?= $pager->hasNext() ? $pager->getNext() : '#' ?>"
               aria-label="<?= lang('Pager.next') ?>"<?= $pager->hasNext() ? '' : ' tabindex="-1" aria-disabled="true"' ?>>
                &raquo;
            </a>
        </li>
    </ul>
</nav>
<?php endif; ?>
