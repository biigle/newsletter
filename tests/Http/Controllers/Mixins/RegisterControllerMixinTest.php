<?php

namespace Biigle\Tests\Modules\Newsletter\Http\Controllers\Mixins;

use Biigle\Modules\Newsletter\NewsletterSubscriber;
use Biigle\Modules\Newsletter\Notifications\VerifyEmail;
use Biigle\User;
use Honeypot;
use Illuminate\Auth\Events\Verified;
use Illuminate\Support\Facades\Notification;
use Session;
use TestCase;

class RegisterControllerMixinTest extends TestCase
{
    public function testCreate()
    {
        config(['biigle.user_registration' => true]);
        config(['biigle.email_verification' => false]);
        Notification::fake();
        Honeypot::disable();

        $this->post('register', [
            '_token'    => Session::token(),
            'email'     => 'a@ma.il',
            'password'  => 'password',
            'firstname' => 'a',
            'lastname'  => 'b',
            'affiliation' => 'something',
            'homepage' => 'honeypotvalue',
            'newsletter' => '1',
        ])->assertRedirect();

        $this->assertEquals(1, NewsletterSubscriber::count());

        $s = NewsletterSubscriber::first();
        $this->assertNotNull($s);
        $this->assertEquals('a@ma.il', $s->email);
        $this->assertNull($s->email_verified_at);
        Notification::assertSentTo([$s], VerifyEmail::class);
    }

    public function testCreateReusesBiigleEmailVerification()
    {
        config([
            'biigle.user_registration' => true,
            'biigle.email_verification' => true,
            'biigle.offline_mode' => false,
        ]);
        Notification::fake();
        Honeypot::disable();

        $this->post('register', [
            '_token'    => Session::token(),
            'email'     => 'a@ma.il',
            'password'  => 'password',
            'firstname' => 'a',
            'lastname'  => 'b',
            'affiliation' => 'something',
            'homepage' => 'honeypotvalue',
            'newsletter' => '1',
        ])->assertRedirect();

        $user = User::where('email', 'a@ma.il')->firstOrFail();
        $subscriber = NewsletterSubscriber::where('email', $user->email)->firstOrFail();
        $this->assertNull($subscriber->email_verified_at);
        $this->assertEquals($user->uuid, $subscriber->registration_user_uuid);
        Notification::assertNotSentTo([$subscriber], VerifyEmail::class);

        $user->markEmailAsVerified();
        event(new Verified($user->fresh()));

        $this->assertNotNull($subscriber->fresh()->email_verified_at);
        $this->assertNull($subscriber->fresh()->registration_user_uuid);
        Notification::assertNotSentTo([$subscriber], VerifyEmail::class);
    }

    public function testVerificationDoesNotConfirmPublicSubscriptionWithoutRegistrationOptIn()
    {
        config([
            'biigle.user_registration' => true,
            'biigle.email_verification' => true,
            'biigle.offline_mode' => false,
        ]);
        Notification::fake();
        Honeypot::disable();

        $this->post('newsletter/subscribe', [
            'email' => 'a@ma.il',
            'homepage' => 'honeypotvalue',
        ])->assertRedirect('newsletter/verify');
        $subscriber = NewsletterSubscriber::where('email', 'a@ma.il')->firstOrFail();
        Notification::assertSentTo([$subscriber], VerifyEmail::class);

        $this->post('register', [
            '_token' => Session::token(),
            'email' => 'a@ma.il',
            'password' => 'password',
            'firstname' => 'a',
            'lastname' => 'b',
            'affiliation' => 'something',
            'homepage' => 'honeypotvalue',
        ])->assertRedirect();

        $user = User::where('email', 'a@ma.il')->firstOrFail();
        $user->markEmailAsVerified();
        event(new Verified($user->fresh()));

        $this->assertNull($subscriber->fresh()->email_verified_at);
        $this->assertNull($subscriber->fresh()->registration_user_uuid);
    }

    public function testRegistrationOptInAssociatesExistingPendingSubscription()
    {
        config([
            'biigle.user_registration' => true,
            'biigle.email_verification' => true,
            'biigle.offline_mode' => false,
        ]);
        Notification::fake();
        Honeypot::disable();
        $subscriber = NewsletterSubscriber::factory()->create(['email' => 'a@ma.il']);

        $this->post('register', [
            '_token' => Session::token(),
            'email' => 'a@ma.il',
            'password' => 'password',
            'firstname' => 'a',
            'lastname' => 'b',
            'affiliation' => 'something',
            'homepage' => 'honeypotvalue',
            'newsletter' => '1',
        ])->assertRedirect();

        $user = User::where('email', 'a@ma.il')->firstOrFail();
        $this->assertEquals($user->uuid, $subscriber->fresh()->registration_user_uuid);
        $this->assertNull($subscriber->fresh()->email_verified_at);

        $user->markEmailAsVerified();
        event(new Verified($user->fresh()));

        $this->assertNotNull($subscriber->fresh()->email_verified_at);
        $this->assertNull($subscriber->fresh()->registration_user_uuid);
    }

    public function testVerificationDoesNotConfirmSubscriptionAfterEmailChange()
    {
        config([
            'biigle.user_registration' => true,
            'biigle.email_verification' => true,
            'biigle.offline_mode' => false,
        ]);
        Notification::fake();
        Honeypot::disable();

        $this->post('register', [
            '_token' => Session::token(),
            'email' => 'a@ma.il',
            'password' => 'password',
            'firstname' => 'a',
            'lastname' => 'b',
            'affiliation' => 'something',
            'homepage' => 'honeypotvalue',
            'newsletter' => '1',
        ])->assertRedirect();

        $user = User::where('email', 'a@ma.il')->firstOrFail();
        $subscriber = NewsletterSubscriber::where('email', $user->email)->firstOrFail();
        $user->email = 'other@ma.il';
        $user->markEmailAsVerified();
        event(new Verified($user->fresh()));

        $this->assertNull($subscriber->fresh()->email_verified_at);
    }

    public function testVerificationWithoutUserUuidDoesNotConfirmPublicSubscription()
    {
        config(['biigle.email_verification' => true, 'biigle.offline_mode' => false]);
        $subscriber = NewsletterSubscriber::factory()->create(['email' => 'a@ma.il']);
        $user = new User;
        $user->email = $subscriber->email;

        event(new Verified($user));

        $this->assertNull($subscriber->fresh()->email_verified_at);
    }

    public function testCreateNo()
    {
        config([
            'biigle.user_registration' => true,
            'biigle.email_verification' => false,
            'biigle.user_registration_confirmation' => false,
        ]);
        Notification::fake();
        Honeypot::disable();

        $this->post('register', [
            '_token'    => Session::token(),
            'email'     => 'a@ma.il',
            'password'  => 'password',
            'firstname' => 'a',
            'lastname'  => 'b',
            'affiliation' => 'something',
            'homepage' => 'honeypotvalue',
        ])->assertRedirect();

        $this->assertEquals(0, NewsletterSubscriber::count());
        Notification::assertNothingSent();
    }

    public function testCreateDuplicate()
    {
        config([
            'biigle.user_registration' => true,
            'biigle.email_verification' => false,
            'biigle.user_registration_confirmation' => false,
        ]);
        Notification::fake();
        $s = NewsletterSubscriber::factory()->create();
        Honeypot::disable();

        $this->post('register', [
            '_token'    => Session::token(),
            'email'     => $s->email,
            'password'  => 'password',
            'firstname' => 'a',
            'lastname'  => 'b',
            'affiliation' => 'something',
            'homepage' => 'honeypotvalue',
            'newsletter' => '1',
        ])->assertRedirect();

        $this->assertEquals(1, NewsletterSubscriber::count());
        Notification::assertNothingSent();
    }
}
