<?php
require_once('components/auth.php');
if (!checkRole(['admin'])) {
    header('Location: index.php');
    exit;
}
if (!saasFeature('update_manager')) {
    $_SESSION['error_message'] = 'Updates are managed by your KWELIE administrator.';
    header('Location: index.php');
    exit;
}
require_once('components/header.php');
require_once(CORE_PATH . 'updater.php');
$localVersionFile = PRIVATE_PATH . '/data/version.txt';
$currentVersion = (is_file($localVersionFile) ? trim((string)file_get_contents($localVersionFile)) : '0.0.0');
$updateInfo = $_SESSION['update_info'] ?? ['core_update' => ['update_available' => false], 'module_updates' => []];
$staleModuleRows = false;
foreach (($updateInfo['module_updates'] ?? []) as $row) {
    if (!isset($row['download_url'])) {
        $staleModuleRows = true;
        break;
    }
}
if ($staleModuleRows) {
    $updateInfo['module_updates'] = checkForModuleUpdates($pdo);
    $_SESSION['update_info']['module_updates'] = $updateInfo['module_updates'];
}
?>
<h1>Update Manager</h1>

<div class="form-container" style="max-width: 800px;">
    <h2>System Status</h2>
    <p><strong>Current Version:</strong> <span id="current-version"><?php echo htmlspecialchars($currentVersion); ?></span></p>
    <p><strong>Update Status:</strong> <span id="update-status-text"
          hx-get="perform_update.php?action=check_fragment"
          hx-trigger="load, every 600s, refresh"
          hx-target="this" hx-swap="innerHTML"></span></p>
    <div id="update-details" style="display: none; margin-top: 15px; padding: 10px; border: 1px solid #ddd; background-color: #f9f9f9;">
        <h4>Release Notes for Version <span id="latest-version-notes"></span>:</h4>
        <pre id="release-notes" style="white-space: pre-wrap;"></pre>
        <p id="github-notes-link" style="display: none; margin-top: 8px;"></p>
    </div>
    <div class="button-group" style="margin-top: 20px;">
        <button id="check-for-updates-btn" class="button">Check for Updates</button>
        <button id="install-update-btn" class="button edit-button" style="display: none;">Install Update</button>
    </div>
    <div id="update-progress" style="display: none; margin-top: 20px;">
        <p><strong>Update in progress... Please do not close this window.</strong></p>
        <div id="update-poll-root"></div>
        <div id="progress-log" style="height: 200px; overflow-y: auto; border: 1px solid #ccc; background: #111; color: #0f0; padding: 10px; font-family: monospace;"></div>
    </div>
</div>

<div id="module-updates-section" style="display: none; margin-top: 30px;">
    <div style="max-width: 800px; margin: 0 auto;">
        <h2 style="text-align: center;">Module Updates</h2>
        <p class="muted" style="text-align: center;">Updates install in one click; the link on a card opens the module's release page on GitHub.</p>
        <div id="module-updates-cards"></div>
    </div>
</div>

<link rel="stylesheet" href="css/table.css">

<script>
document.addEventListener('DOMContentLoaded', function() {
    const checkBtn = document.getElementById('check-for-updates-btn');
    const installBtn = document.getElementById('install-update-btn');
    const statusText = document.getElementById('update-status-text');
    const updateDetails = document.getElementById('update-details');
    const latestVersionNotes = document.getElementById('latest-version-notes');
    const releaseNotes = document.getElementById('release-notes');
    const githubNotesLink = document.getElementById('github-notes-link');
    const updateProgress = document.getElementById('update-progress');
    const progressLog = document.getElementById('progress-log');
    const moduleUpdatesSection = document.getElementById('module-updates-section');
    const moduleUpdatesCards = document.getElementById('module-updates-cards');

    function displayCoreUpdateStatus(info) {
        if (!info) return;
        if (info.error) {
            statusText.textContent = 'Error: ' + info.error;
            statusText.style.color = 'red';
            installBtn.style.display = 'none';
            updateDetails.style.display = 'none';
        } else if (info.update_available) {
            statusText.textContent = 'A core system update is available! Version: ' + info.latest_version;
            statusText.style.color = 'green';
            installBtn.style.display = 'inline-block';
            latestVersionNotes.textContent = info.latest_version;
            releaseNotes.textContent = info.notes;
            if (info.github_release_url) {
                githubNotesLink.innerHTML = 'Full release notes on <a href="' + info.github_release_url + '" target="_blank" rel="noopener noreferrer">GitHub</a> &rarr;';
                githubNotesLink.style.display = 'block';
            } else {
                githubNotesLink.style.display = 'none';
            }
            updateDetails.style.display = 'block';
        } else {
            statusText.textContent = 'Your application is up to date.';
            statusText.style.color = 'inherit';
            installBtn.style.display = 'none';
            githubNotesLink.style.display = 'none';
            updateDetails.style.display = 'none';
        }
    }

    function escHtml(s) {
        const d = document.createElement('div');
        d.textContent = (s === null || s === undefined) ? '' : String(s);
        return d.innerHTML;
    }

    function displayModuleUpdates(updates) {
        moduleUpdatesCards.innerHTML = '';
        if (!updates || updates.length === 0) {
            moduleUpdatesSection.style.display = 'none';
            return;
        }

        moduleUpdatesSection.style.display = 'block';
        updates.forEach(mod => {
            const card = document.createElement('div');
            card.className = 'form-container';
            card.style.marginBottom = '20px';
            card.style.maxWidth = '800px';

            const ghBtn = mod.page_url
                ? '<a href="' + escHtml(mod.page_url) + '" class="button button-sm" target="_blank" rel="noopener noreferrer">Full release notes on GitHub &rarr;</a>'
                : '';
            let notesHtml = '';
            if (mod.notes || ghBtn) {
                notesHtml = '<div style="display: block; margin-top: 15px; padding: 10px; border: 1px solid #ddd; background-color: #f9f9f9;">'
                    + (mod.notes ? '<h4>Release Notes for Version ' + escHtml(mod.new_version) + ':</h4>'
                        + '<pre style="white-space: pre-wrap; max-height: 220px; overflow-y: auto;">' + escHtml(mod.notes) + '</pre>' : '')
                    + (ghBtn ? '<p style="margin-top: 8px;">' + ghBtn + '</p>' : '')
                    + '</div>';
            }

            let btns = '';
            if (mod.download_url) {
                btns += '<button type="button" class="button edit-button module-update-btn"'
                    + ' data-path="' + escHtml(mod.path) + '" data-url="' + escHtml(mod.download_url) + '"'
                    + ' data-ver="' + escHtml(mod.new_version) + '" data-digest="' + escHtml(mod.digest || '') + '">Update</button>';
            } else {
                btns += '<button type="button" class="button edit-button" disabled title="No direct download URL for this update — open the release page instead.">Update</button>';
            }

            card.innerHTML =
                '<h2>' + escHtml(mod.name) + '</h2>'
                + '<p><strong>Current Version:</strong> ' + escHtml(mod.current_version) + '</p>'
                + '<p><strong>Update Status:</strong> <span style="color: green;">A module update is available! Version: ' + escHtml(mod.new_version) + '</span></p>'
                + notesHtml
                + '<div class="button-group" style="margin-top: 20px;">' + btns + '</div>'
                + '<div class="module-update-msg" style="margin-top: 10px;"></div>';
            moduleUpdatesCards.appendChild(card);
        });

        moduleUpdatesCards.querySelectorAll('.module-update-btn').forEach(btn => {
            btn.addEventListener('click', function() {
                const msg = btn.closest('.form-container').querySelector('.module-update-msg');
                if (!confirm('Update to version ' + btn.dataset.ver + '? The current version will be backed up. Continue?')) {
                    return;
                }
                btn.disabled = true;
                msg.textContent = 'Updating…';
                msg.style.color = 'inherit';
                const fd = new FormData();
                fd.append('module_path', btn.dataset.path);
                fd.append('download_url', btn.dataset.url);
                fd.append('new_version', btn.dataset.ver);
                fd.append('digest', btn.dataset.digest);
                fetch('perform_update.php?action=install_module', {
                    method: 'POST',
                    headers: { 'X-CSRF-Token': window.CSRF_TOKEN || '' },
                    body: fd
                })
                    .then(response => response.json())
                    .then(data => {
                        if (data.ok) {
                            msg.textContent = data.message || 'Updated.';
                            msg.style.color = 'green';
                            setTimeout(function() { checkBtn.click(); }, 900);
                        } else {
                            msg.textContent = data.message || 'Update failed.';
                            msg.style.color = 'red';
                            btn.disabled = false;
                        }
                    })
                    .catch(() => {
                        msg.textContent = 'Update failed (network).';
                        msg.style.color = 'red';
                        btn.disabled = false;
                    });
            });
        });
    }

    const initialUpdateInfo = <?php echo json_encode($updateInfo); ?>;
    displayCoreUpdateStatus(initialUpdateInfo.core_update);
    displayModuleUpdates(initialUpdateInfo.module_updates);

    checkBtn.addEventListener('click', function() {
        statusText.textContent = 'Checking for updates...';
        checkBtn.disabled = true;
        fetch('perform_update.php?action=check')
            .then(response => response.json())
            .then(data => {
                displayCoreUpdateStatus(data.core_update || { update_available: false });
                displayModuleUpdates(data.module_updates || []);
                checkBtn.disabled = false;
            })
            .catch(error => {
                console.error('Error:', error);
                statusText.textContent = 'Failed to check for updates. See console for details.';
                statusText.style.color = 'red';
                checkBtn.disabled = false;
            });
    });

    installBtn.addEventListener('click', function() {
        if (!confirm('This will start the core system update process. The application will be backed up first. Continue?')) {
            return;
        }
        installBtn.disabled = true;
        checkBtn.disabled = true;
        updateProgress.style.display = 'block';
        progressLog.innerHTML = 'Starting update...<br>';
        fetch('perform_update.php?action=install', {
            headers: { 'X-CSRF-Token': window.CSRF_TOKEN || '' }
        })
            .then(response => response.json())
            .then(data => {
                if (data.started) {
                    const root = document.getElementById('update-poll-root');
                    root.setAttribute('hx-get', 'perform_update.php?action=progress_fragment&token=' + encodeURIComponent(data.token));
                    root.setAttribute('hx-trigger', 'every 1s');
                    htmx.process(root);
                } else {
                    progressLog.innerHTML += '<span style="color: #f00;">' + (data.message || 'Could not start the update.') + '</span><br>';
                    statusText.textContent = 'Update not started.';
                    installBtn.disabled = false;
                    checkBtn.disabled = false;
                }
            })
            .catch(error => {
                console.error('Error:', error);
                progressLog.innerHTML += '<span style="color: #f00;">A critical error occurred. Check the browser console and server logs.</span><br>';
                statusText.textContent = 'Update failed due to a critical error.';
                installBtn.disabled = false;
                checkBtn.disabled = false;
            });
    });

    document.addEventListener('updateFinished', function() {
        const root = document.getElementById('update-poll-root');
        if (root) {
            root.removeAttribute('hx-trigger');
            htmx.process(root);
        }
        htmx.trigger(document.getElementById('update-status-text'), 'refresh');
    });
});
</script>
<?php require_once('components/footer.php'); ?>
