<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
?>
<div id="wrapper" class="active">
    <?php include_once __DIR__ . '/../header.php'; ?>
    <div id="page-content-wrapper">
        <div class="page-content inset" style="padding: 36px 20px;">
            <div class="container-fluid">
                <div style="max-width: 480px; margin: 60px auto; background: #ffffff; border: 1px solid #e2e8f0; border-radius: 14px; padding: 44px 30px; text-align: center; box-shadow: 0 10px 28px rgba(15, 23, 42, 0.06);">
                    <h2 style="margin: 0; font-size: 26px; font-weight: 700; color: #0f172a;">
                        Coming Soon
                    </h2>
                </div>
            </div>
        </div>
    </div>
</div>
