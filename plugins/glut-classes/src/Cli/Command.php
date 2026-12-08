<?php

namespace Glut\Classes\Cli;

use Glut\Classes\Service\Scheduler;
use WP_CLI;

defined('ABSPATH') || exit;

final class Command
{
    public function __construct(private Scheduler $scheduler)
    {
    }

    /**
     * Create sessions from the weekly slots.
     *
     * [--days=<days>]
     * : How many days ahead.
     */
    public function generate(array $args, array $assoc): void
    {
        $days = isset($assoc['days']) ? absint($assoc['days']) : null;
        WP_CLI::success(sprintf('%d sessions created.', $this->scheduler->generate($days)));
    }

    /**
     * Send due reminder emails now.
     */
    public function remind(): void
    {
        WP_CLI::success(sprintf('%d reminders sent.', $this->scheduler->sendReminders()));
    }

    /**
     * Send due membership renewal notices now.
     */
    public function renewals(): void
    {
        WP_CLI::success(sprintf('%d renewal notices sent.', $this->scheduler->sendRenewalNotices()));
    }
}
