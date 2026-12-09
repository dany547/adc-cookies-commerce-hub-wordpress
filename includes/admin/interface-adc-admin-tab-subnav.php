<?php
/**
 * Optional contract for admin tabs with their own secondary navigation.
 *
 * @package ADC_Marketing
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

/**
 * The shell prints this navigation outside the settings form.
 */
interface ADC_Admin_Tab_Subnav_Interface
{
    public function render_subnav(): void;
}
