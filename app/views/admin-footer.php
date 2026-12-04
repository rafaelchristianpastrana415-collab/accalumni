        </main>

        <footer class="admin-footer">
            <span>ACC Alumni Management System &middot; <?= date('Y') ?></span>
            <span>Signed in as <?= e(current_admin()['full_name'] ?? 'Administrator') ?></span>
        </footer>
    </div>
</div>
<div class="sidebar-scrim" data-sidebar-scrim hidden></div>
<script src="<?= e(asset_url('assets/js/app.js')) ?>"></script>
</body>
</html>
