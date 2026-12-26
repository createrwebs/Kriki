<?php

namespace Tests\Feature;

use Tests\TestCase;

final class ConfirmDialogTest extends TestCase
{
    public function test_the_cancel_button_closes_its_own_dialog(): void
    {
        $view = $this->blade('<krikkit:confirm name="delete-project" title="Delete?"><x-slot:action><span>go</span></x-slot:action></krikkit:confirm>');

        $view->assertDontSee('@js(', false);
        $view->assertSee("\$dispatch('krikkit-modal-close', 'delete-project')", false);
    }
}
