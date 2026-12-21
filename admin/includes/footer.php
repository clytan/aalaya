    </main>

    <!-- Sidebar Overlay -->
    <div class="sidebar-overlay" id="sidebarOverlay"></div>

    <!-- Scripts -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script src="../assets/js/toast.js?v=<?php echo @filemtime(__DIR__ . '/../../assets/js/toast.js'); ?>"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const sidebar = document.querySelector('.sidebar');
            const toggle = document.getElementById('sidebarToggle');
            const overlay = document.getElementById('sidebarOverlay');

            if (toggle) {
                toggle.addEventListener('click', function(e) {
                    e.stopPropagation();
                    sidebar.classList.toggle('show');
                    if (overlay) overlay.classList.toggle('show');
                });
            }

            // Close sidebar when clicking overlay
            if (overlay) {
                overlay.addEventListener('click', function() {
                    sidebar.classList.remove('show');
                    overlay.classList.remove('show');
                });
            }

            // Close sidebar when clicking a nav link on mobile
            const navLinks = document.querySelectorAll('.nav-link');
            navLinks.forEach(link => {
                link.addEventListener('click', () => {
                    if (window.innerWidth <= 1100) {
                        sidebar.classList.remove('show');
                        if (overlay) overlay.classList.remove('show');
                    }
                });
            });

            const globalSearch = document.getElementById('adminGlobalSearch');
            if (globalSearch) {
                globalSearch.addEventListener('input', function () {
                    const query = this.value.trim().toLowerCase();
                    const rows = document.querySelectorAll('.table-responsive table tbody tr');

                    rows.forEach(row => {
                        const isPlaceholder = row.querySelector('td[colspan]');
                        if (isPlaceholder) return;

                        const rowText = row.textContent.toLowerCase();
                        row.style.display = !query || rowText.includes(query) ? '' : 'none';
                    });
                });
            }
        });
    </script>

</body>
</html>

