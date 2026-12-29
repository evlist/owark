<?php
/**
 * SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 *
 * Leaves one address due and the task ready to run now.
 *
 * @package owark
 */

update_option( 'owark_settings', array_merge( Owark_Settings::get(), array( 'capture' => true ) ) );
wp_insert_post( array( 'post_title' => 'big', 'post_status' => 'publish', 'post_content' => '<a href="http://web/big">big</a>' ) );
wp_clear_scheduled_hook( Owark_Runner::EVENT );
// As an earlier version left it.
wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', Owark_Runner::EVENT );
Owark_Runner::schedule();
echo Owark_Runner::SCHEDULE === wp_get_schedule( Owark_Runner::EVENT ) ? "ok   the task is scheduled every minute\n" : "FAIL the task is not rescheduled\n";
