<?php

namespace Tests\Feature;

use App\Lab\Builder\BlueprintSchema;
use App\Lab\Builder\SiteContact;
use App\Lab\Builder\TemplateCatalog;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class SiteContactTest extends TestCase
{
    public function test_the_contact_details_a_thai_shop_uses_are_accepted(): void
    {
        $contact = ['phone' => '081-234-5678', 'line' => '@yimdental', 'facebook' => 'https://www.facebook.com/yimdental', 'instagram' => 'https://www.instagram.com/yimdental', 'email' => 'hello@yimdental.co.th', 'hours' => 'จันทร์ถึงเสาร์ 9:00 ถึง 18:00', 'float' => true];

        $this->assertSame([], SiteContact::problems($contact));
    }

    public function test_line_can_be_an_id_or_a_line_link(): void
    {
        foreach (['@shop', 'https://line.me/R/ti/p/@shop', 'https://lin.ee/AbC123'] as $line) {
            $this->assertSame([], SiteContact::problems(['line' => $line]), $line);
        }
        foreach (['shop with space', 'https://evil.test/line', 'javascript:alert(1)'] as $line) {
            $this->assertArrayHasKey('line', SiteContact::problems(['line' => $line]), $line);
        }
    }

    public function test_bad_details_are_named(): void
    {
        $problems = SiteContact::problems(['phone' => 'call me', 'facebook' => 'https://evil.test/x', 'email' => 'no', 'hours' => str_repeat('ก', 121), 'float' => 'yes']);

        $this->assertSame(['phone', 'facebook', 'email', 'hours', 'float'], array_keys($problems));
    }

    public function test_links_are_built_from_the_details(): void
    {
        $links = SiteContact::links(['phone' => '081-234 5678', 'line' => '@shop', 'email' => 'a@b.co']);

        $this->assertSame('tel:0812345678', $links['phone']);
        $this->assertSame('https://line.me/R/ti/p/@shop', $links['line']);
        $this->assertSame('mailto:a@b.co', $links['email']);
    }

    public function test_contact_details_pass_the_schema(): void
    {
        $bp = (new TemplateCatalog)->blueprint('business', 'booking-clinic', 'คลินิกฟันดี');
        $bp['shared']['contact'] = ['phone' => '021234567', 'line' => '@clinic'];

        $this->assertSame($bp, (new BlueprintSchema)->validate($bp));
    }

    public function test_the_schema_refuses_bad_contact_details(): void
    {
        $bp = (new TemplateCatalog)->blueprint('business', 'booking-clinic', 'คลินิกฟันดี');
        $bp['shared']['contact'] = ['line' => 'https://evil.test'];

        try {
            (new BlueprintSchema)->validate($bp);
            $this->fail('expected a validation error');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('shared.contact.line', $e->errors());
        }
    }

    public function test_unknown_contact_keys_are_refused(): void
    {
        $bp = (new TemplateCatalog)->blueprint('business', 'booking-clinic', 'คลินิกฟันดี');
        $bp['shared']['contact'] = ['whatsapp' => '+66812345678'];

        $this->expectException(ValidationException::class);
        (new BlueprintSchema)->validate($bp);
    }

    public function test_clean_keeps_good_details_and_drops_bad_ones(): void
    {
        $this->assertSame(['phone' => '021234567'], SiteContact::clean(['phone' => '021234567', 'line' => 'not a line id!', 'other' => 'x']));
        $this->assertNull(SiteContact::clean(['line' => 'bad bad']));
        $this->assertNull(SiteContact::clean('nope'));
    }
}
