        </div> <!-- .content-wrapper -->
    </main> <!-- .main-content -->

    <div id="wpm-admin-footer">
        Desenvolvido por <a href="https://wpmasters.com.br" target="_blank">WP Masters</a> &copy; <?php echo date('Y'); ?>
    </div>

    <script>
        // Mobile Sidebar Logic
        const toggle = document.getElementById('mobile-menu-toggle');
        const sidebar = document.getElementById('sidebar');
        const overlay = document.getElementById('sidebar-overlay');

        if (toggle) {
            toggle.addEventListener('click', () => {
                sidebar.classList.toggle('open');
                overlay.classList.toggle('show');
            });
        }

        if (overlay) {
            overlay.addEventListener('click', () => {
                sidebar.classList.remove('open');
                overlay.classList.remove('show');
            });
        }
    </script>
</body>
</html>
