<?php

namespace Tests\Feature\Auth;

use App\Models\InviteCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Fortify\Features;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->skipUnlessFortifyHas(Features::registration());
    }

    public function test_registration_screen_can_be_rendered()
    {
        $response = $this->get(route('register'));

        $response->assertOk();
    }

    public function test_new_users_can_register_with_an_invite()
    {
        InviteCode::query()->create(['code' => 'ABCD-1234', 'uses_left' => 1]);

        $response = $this->post(route('register.store'), [
            'invite_code' => 'abcd-1234',
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('home', absolute: false));
        $this->assertSame(0, InviteCode::query()->first()->uses_left);
    }

    public function test_registration_needs_a_usable_invite()
    {
        InviteCode::query()->create(['code' => 'USED-0000', 'uses_left' => 0]);
        $data = ['name' => 'X', 'email' => 'x@example.com', 'password' => 'password', 'password_confirmation' => 'password'];

        $this->post(route('register.store'), $data)->assertSessionHasErrors('invite_code');
        $this->post(route('register.store'), $data + ['invite_code' => 'USED-0000'])->assertSessionHasErrors('invite_code');
        $this->post(route('register.store'), $data + ['invite_code' => 'NOPE-NOPE'])->assertSessionHasErrors('invite_code');
        $this->assertGuest();
    }
}
