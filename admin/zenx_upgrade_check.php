<?php
/**
 * zenX Upgrade Readiness Check. Read only.
 * @license GNU General Public License V2.0
 */
require 'includes/application_top.php';
require_once __DIR__ . '/includes/classes/ZenxUpgradeChecker.php';

$checker = new ZenxUpgradeChecker(DIR_FS_CATALOG, basename(DIR_FS_ADMIN), dirname(__DIR__) . '/manifests');
$versions = $checker->versions();
$current = PROJECT_VERSION_MAJOR . '.' . PROJECT_VERSION_MINOR;
$latest = (string)end($versions);
$target = (string)($_GET['target'] ?? $latest);
if (!in_array($target, $versions, true)) {
    $target = $latest;
}
$run = isset($_GET['run']) && in_array($current, $versions, true) && version_compare($target, $current, '>=');

$sections = [];
if ($run) {
    @set_time_limit(180);
    $scan = $checker->scan($current, $target);

    $installed = [];
    $rows = $db->Execute("SELECT unique_key, version FROM " . TABLE_PLUGIN_CONTROL . " WHERE status > 0");
    foreach ($rows as $row) {
        $installed[$row['unique_key']] = $row['version'];
    }

    $edited = [];
    $notes = ['changed' => 'Zen Cart also changed this file: your edit must be merged',
        'removed' => 'not in the new release', 'same' => 'the new release did not change it, but copying the new files will overwrite your edit'];
    foreach ($scan['edited'] as $file => $state) {
        $edited[] = $file . ' (' . $notes[$state] . ')';
    }
    $sections['Zen Cart files you changed'] = $edited;

    $overrides = [];
    foreach ($scan['overrides'] as $file => $info) {
        $overrides[] = $file . ' (copy of ' . $info['original'] . ', which ' . ($info['state'] === 'removed' ? 'is gone in' : 'changed in') . ' ' . $target . ')';
    }
    $sections['Template copies that are out of date'] = $overrides;
    $sections['Your files that the new release would overwrite'] = $scan['clash'];

    $plugins = [];
    foreach ($checker->plugins($target, $installed) as $key => $info) {
        $says = ['yes' => 'lists ' . $target, 'no' => 'does NOT list ' . $target . ': look for a newer version and test it',
            'unsaid' => 'does not say which versions it supports: test it'];
        $plugins[] = $key . ' ' . $info['version'] . ' (' . $says[$info['state']] . ')';
    }
    $sections['Installed plugins'] = $plugins;
    $sections['Files added to Zen Cart (keep a backup of these)'] = $scan['added'];
    $sections['Zen Cart files that are missing'] = $scan['missing'];
    $sections['Files that could not be read'] = $scan['unreadable'];

    if (isset($_GET['download'])) {
        header('Content-Type: text/plain; charset=utf-8');
        header('Content-Disposition: attachment; filename="upgrade-check-' . $target . '.txt"');
        echo "Upgrade readiness: Zen Cart $current to $target\nPHP on this server: " . PHP_VERSION . "\nFiles checked: {$scan['checked']}\n";
        foreach ($sections as $title => $items) {
            echo "\n$title (" . count($items) . ")\n" . ($items === [] ? "  none\n" : '  ' . implode("\n  ", $items) . "\n");
        }
        require DIR_WS_INCLUDES . 'application_bottom.php';
        exit;
    }
}
?>
<!doctype html>
<html <?php echo HTML_PARAMS; ?>>
<head>
<?php require DIR_WS_INCLUDES . 'admin_html_head.php'; ?>
</head>
<body>
<?php require DIR_WS_INCLUDES . 'header.php'; ?>
<div class="container-fluid">
  <h1>zenX Upgrade Readiness Check</h1>
  <p>Your store runs Zen Cart <strong><?= zen_output_string_protected($current) ?></strong> on PHP <?= zen_output_string_protected(PHP_VERSION) ?>. This page only reads files. It changes nothing.</p>
<?php if (!in_array($current, $versions, true)) { ?>
  <div class="alert alert-warning">There is no file list for Zen Cart <?= zen_output_string_protected($current) ?>, so the files cannot be compared.</div>
<?php } else { ?>
  <?= zen_draw_form('check', FILENAME_ZENX_UPGRADE_CHECK, '', 'get', 'class="form-inline"') ?>
    <?= zen_hide_session_id() . zen_draw_hidden_field('cmd', FILENAME_ZENX_UPGRADE_CHECK) . zen_draw_hidden_field('run', '1') ?>
    <label>Upgrade to
      <select name="target" class="form-control">
<?php foreach (array_reverse($versions) as $version) {
    if (version_compare($version, $current, '>=')) { ?>
        <option value="<?= $version ?>"<?= $version === $target ? ' selected' : '' ?>><?= $version ?></option>
<?php } } ?>
      </select>
    </label>
    <button type="submit" class="btn btn-primary">Check my store</button>
  </form>
<?php } ?>
<?php if ($run) { ?>
<?php if ($target === $current) { ?>
  <p class="alert alert-info">This is the version you already run, so this shows what differs from the original files.</p>
<?php } ?>
  <p><?= (int)$scan['checked'] ?> files checked.
    <a class="btn btn-default" href="<?= zen_href_link(FILENAME_ZENX_UPGRADE_CHECK, 'run=1&download=1&target=' . $target) ?>">Download report</a></p>
<?php foreach ($sections as $title => $items) { ?>
  <h3><?= zen_output_string_protected($title) ?> (<?= count($items) ?>)</h3>
<?php if ($items === []) { ?>
  <p>None.</p>
<?php } else { ?>
  <ul>
<?php foreach ($items as $item) { ?>
    <li><?= zen_output_string_protected($item) ?></li>
<?php } ?>
  </ul>
<?php } } ?>
  <p>This compares files only. It does not test your code or your database. Back up and try the upgrade on a copy of your store first.</p>
<?php } ?>
</div>
<?php require DIR_WS_INCLUDES . 'footer.php'; ?>
</body>
</html>
<?php require DIR_WS_INCLUDES . 'application_bottom.php'; ?>
