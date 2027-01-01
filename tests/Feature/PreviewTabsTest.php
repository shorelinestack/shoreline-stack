<?php

namespace Tests\Feature;

use App\Notifications\CustomerSetup;
use App\Notifications\StudioNotice;
use App\Support\PreviewTabs;
use Tests\TestCase;

class PreviewTabsTest extends TestCase
{
    public function test_only_local_staging_uses_separate_mail_hosts(): void
    {
        config(['app.url'=>'http://127.0.0.1:8190']);
        $this->assertFalse(PreviewTabs::enabled());
        $this->app['env'] = 'staging';
        $customer = (object)['email'=>'customer@example.test'];
        $setup = (new CustomerSetup('example'))->toMail($customer);
        $this->assertStringStartsWith('http://customer.localhost:8190/reset-password/', $setup->actionUrl);
        $notice = new StudioNotice('Subject', 'Message', '/admin', true);
        $this->assertSame('http://admin.localhost:8190/admin', $notice->toMail($customer)->actionUrl);
        config(['app.url'=>'https://shorelinestack.com']);
        $this->assertSame('https://shorelinestack.com/admin', $notice->toMail($customer)->actionUrl);
    }
}
