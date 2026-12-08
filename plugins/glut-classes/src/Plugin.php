<?php

namespace Glut\Classes;

use Glut\Classes\Admin\Admin;
use Glut\Classes\Cli\Command;
use Glut\Classes\Commerce\WooCommerce;
use Glut\Classes\Content\PostTypes;
use Glut\Classes\Data\Bookings;
use Glut\Classes\Data\Ledger;
use Glut\Classes\Data\Sessions;
use Glut\Classes\Data\Slots;
use Glut\Classes\Domain\Policy;
use Glut\Classes\Front\Block;
use Glut\Classes\Front\Shortcodes;
use Glut\Classes\Install\Schema;
use Glut\Classes\Rest\Controller;
use Glut\Classes\Service\BookingService;
use Glut\Classes\Service\Mailer;
use Glut\Classes\Service\Memberships;
use Glut\Classes\Service\Presenter;
use Glut\Classes\Service\Scheduler;
use Glut\Classes\Service\Timetable;

defined('ABSPATH') || exit;

final class Plugin
{
    private static ?Plugin $instance = null;
    private array $services = [];

    public static function instance(): Plugin
    {
        return self::$instance ??= new self();
    }

    public function boot(): void
    {
        Schema::maybeUpgrade();
        add_action('init', static fn() => load_plugin_textdomain('glut-classes', false, dirname(plugin_basename(GLUT_CLASSES_FILE)) . '/languages'));
        (new PostTypes())->register();
        $this->scheduler()->register();
        (new Controller($this->booking(), $this->timetable()))->register();
        $shortcodes = new Shortcodes($this->timetable(), $this->booking());
        $shortcodes->register();
        (new Block($shortcodes))->register();
        (new WooCommerce($this->ledger(), $this->memberships(), $this->booking(), $this->sessions()))->register();
        if (is_admin()) {
            (new Admin(new Slots(), $this->sessions(), $this->bookings(), $this->ledger(), $this->memberships(), $this->booking(), $this->scheduler(), $this->presenter()))->register();
        }
        if (defined('WP_CLI') && WP_CLI) {
            \WP_CLI::add_command('glut', new Command($this->scheduler()));
        }
    }

    public function booking(): BookingService
    {
        return $this->services['booking'] ??= new BookingService(
            $this->sessions(),
            $this->bookings(),
            $this->ledger(),
            $this->memberships(),
            $this->policy(),
            $this->mailer()
        );
    }

    public function timetable(): Timetable
    {
        return $this->services['timetable'] ??= new Timetable($this->sessions(), $this->bookings(), $this->ledger(), $this->memberships(), $this->presenter(), $this->policy());
    }

    public function scheduler(): Scheduler
    {
        return $this->services['scheduler'] ??= new Scheduler(new Slots(), $this->sessions(), $this->bookings(), $this->memberships(), $this->mailer());
    }

    public function ledger(): Ledger
    {
        return $this->services['ledger'] ??= new Ledger();
    }

    public function memberships(): Memberships
    {
        return $this->services['memberships'] ??= new Memberships();
    }

    public function sessions(): Sessions
    {
        return $this->services['sessions'] ??= new Sessions();
    }

    public function bookings(): Bookings
    {
        return $this->services['bookings'] ??= new Bookings();
    }

    public function policy(): Policy
    {
        return $this->services['policy'] ??= new Policy(Settings::get('cutoff_hours'));
    }

    private function presenter(): Presenter
    {
        return $this->services['presenter'] ??= new Presenter($this->policy());
    }

    private function mailer(): Mailer
    {
        return $this->services['mailer'] ??= new Mailer($this->bookings(), $this->sessions(), $this->presenter());
    }
}
