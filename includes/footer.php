</main>

<footer class="site-footer">
    <div class="container footer-inner">
        <div>
            <strong><?= e($platformName) ?></strong> — PUSL2019 Assessment 1 (C1) Coursework Application
        </div>
        <div class="footer-meta">
            All monetary figures in <?= e(app_config()['app']['currency_code'] ?? 'LKR') ?> &middot; PHP 8+ PDO &amp; MySQL 8 InnoDB
        </div>
    </div>
</footer>
</body>
</html>
