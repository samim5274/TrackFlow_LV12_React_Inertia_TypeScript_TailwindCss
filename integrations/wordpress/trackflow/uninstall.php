<?php

defined('WP_UNINSTALL_PLUGIN') || exit;

delete_option('trackflow_settings');
delete_option('trackflow_secret_key');
