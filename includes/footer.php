<?php
$skipMainContainer = !empty($skipMainContainer);
$useFluidContainer = !empty($useFluidContainer);
$footerContainerClass = $useFluidContainer ? 'container-fluid px-4' : 'container';
?>
<?php if (!$skipMainContainer): ?>
    </div>
<?php endif; ?>
</main>

<footer class="pms-footer py-4 mt-auto">
    <div class="<?= e($footerContainerClass) ?>">
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-center gap-3 text-muted small">
            <div class="d-flex align-items-center gap-2">
                <i class="bi bi-p-square-fill text-primary fs-5"></i>
                <span>&copy; <?= date('Y') ?> <strong>ParkSmart</strong> &mdash; Smart Parking Management System</span>
            </div>
            <div class="d-flex flex-wrap align-items-center gap-3">
                <a href="<?= e(appUrl('index.php')) ?>">Home</a>
                <a href="<?= e(appUrl('about.php')) ?>">About</a>
                <a href="<?= e(appUrl('contact.php')) ?>">Contact</a>
                <?php if (function_exists('isLoggedIn') && isLoggedIn()): ?>
                    <a href="<?= e(appUrl(getRoleDashboardPath((string) currentUserRole()))) ?>">Dashboard</a>
                <?php else: ?>
                    <a href="<?= e(appUrl('auth/login.php')) ?>">Login</a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= e(appUrl('assets/js/validation.js')) ?>"></script>
</body>
</html>
