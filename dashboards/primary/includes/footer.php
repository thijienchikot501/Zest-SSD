    </main>
    
    <footer class="dashboard-footer">
        <div class="footer-content">
            <p>&copy; <?php echo date('Y'); ?> <?php echo APP_NAME; ?>. All rights reserved.</p>
            <p>Education Level: <?php echo EDUCATION_LEVELS[$_SESSION['education_level']] ?? 'Primary'; ?></p>
        </div>
    </footer>
    
    <script src="../../assets/js/main.js"></script>
</body>
</html>