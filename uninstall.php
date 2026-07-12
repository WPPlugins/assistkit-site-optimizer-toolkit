<?php
// if uninstall.php is not called by WordPress, die
if (! defined('WP_UNINSTALL_PLUGIN')) {
    die;
}

delete_transient('assistkit_sot_diagnostics_results');

foreach (wp_load_alloptions() as $assistkit_sot_option => $assistkit_sot_value) {
    if (strpos($assistkit_sot_option, 'assistkit_sot_') === 0) {
        delete_option($assistkit_sot_option);
    }
}
