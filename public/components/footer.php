<?php
?>
</main>

<div id="helpModal" class="help-modal" style="display:none;">
    <div class="help-modal-content">
        <div class="help-modal-header">
            <h2 id="helpModalTitle">Help</h2>
            <div class="help-modal-controls">
                <label for="dontShowAgain" class="dont-show-again-label" style="display:none;">
                    <input type="checkbox" id="dontShowAgain"> Don't show this again
                </label>
                <span id="helpModalClose" class="help-modal-close">×</span>
            </div>
        </div>
        <div class="help-modal-body">
            <iframe id="helpFrame" src="about:blank" frameborder="0"></iframe>
        </div>
    </div>
</div>


<footer>
    <p>© <?php echo date("Y"); ?> KWELIE Double Entry Accounting System</p>
</footer>

<script>
    window.donnotec_show_quickstart = <?php
        if (isset($_SESSION['show_quickstart']) && $_SESSION['show_quickstart'] === true) {
            echo 'true';
        } else {
            echo 'false';
        }
    ?>;
</script>
<?php do_action('RENDER_FOOTER_SCRIPTS'); ?>
</body>
</html>