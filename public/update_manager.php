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
$localVersionFile = PRIVATE_PATH . '/data/version.txt';
$currentVersion = (is_file($localVersionFile) ? trim((string)file_get_contents($localVersionFile)) : '0.0.0');
$updateInfo = $_SESSION['update_info'] ?? ['core_update' => ['update_available' => false], 'module_updates' => []];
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

<div id="module-updates-section" style="display: none; margin-top: 30px;" class="form-container">
    <h2>Module Updates</h2>
    <p>Download the updated module file (.dmod) from the module's page and then install it using the <a href="module_manager.php?tab=store">Module Manager</a>.</p>
    <table id="module-updates-table" style="width:100%;">
        <thead>
            <tr>
                <th>Module Name</th>
                <th>Current</th>
                <th>Available</th>
                <th>Summary</th>
                <th>Action</th>
            </tr>
        </thead>
        <tbody>
        </tbody>
    </table>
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
    const moduleUpdatesTableBody = document.querySelector('#module-updates-table tbody');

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

    function displayModuleUpdates(updates) {
        moduleUpdatesTableBody.innerHTML = '';
        if (!updates || updates.length === 0) {
            moduleUpdatesSection.style.display = 'none';
            return;
        }

        moduleUpdatesSection.style.display = 'block';
        updates.forEach(mod => {
            const row = moduleUpdatesTableBody.insertRow();
            row.innerHTML = `
                <td>${mod.name}</td>
                <td>${mod.current_version}</td>
                <td>${mod.new_version}</td>
                <td>${mod.summary}</td>
                <td><a href="${mod.page_url}" class="button" target="_blank" rel="noopener noreferrer">Download Page</a></td>
            `;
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
