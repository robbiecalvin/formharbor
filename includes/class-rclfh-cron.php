<?php
// The plugin stores form definitions and inbox data in its own database tables.
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class RCLFH_Cron {

    public function hooks() {
        add_action( 'rclfh_daily_cleanup', array( $this, 'cleanup_submissions' ) );
    }

    public function cleanup_submissions() {
        global $wpdb;

        $settings       = rclfh_get_settings();
        $retention_days = max( 1, absint( $settings['retention_days'] ) );
        $cutoff_gmt     = gmdate( 'Y-m-d H:i:s', time() - ( DAY_IN_SECONDS * $retention_days ) );
        $cutoff_local   = get_date_from_gmt( $cutoff_gmt );

        $table = rclfh_table_submissions();

        $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE created_at < %s", $table, $cutoff_local ) );
    }
}
