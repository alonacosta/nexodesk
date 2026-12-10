<?php

use App\Enums\CompanyRole;
use App\Models\Company;
use App\Models\CompanyInvitation;
use App\Models\User;
use App\Notifications\CompanyInvitationNotification;
use Illuminate\Support\Facades\Notification;

test('authorized company members can invite a new member', function (CompanyRole $role) {
    // Arrange
    $this->freezeTime();

    Notification::fake();

    $company = Company::factory()->create();
    $user = User::factory()->create();

    $company->users()->attach($user->id, ['role' => $role->value]);

    $email = 'new-member@example.com';

    // Act
    $this->actingAs($user)
        ->post(route('companies.invitations.store', [
            'company' => $company->slug,
        ]), [
            'email' => $email,
        ])->assertSessionHasNoErrors()
        ->assertRedirect(route('companies.members.index', [
            'company' => $company->slug,
        ]));

    // Assert
    $this->assertDatabaseHas('company_invitations', [
        'company_id' => $company->id,
        'invited_by' => $user->id,
        'email' => $email,
    ]);

    $invitation = CompanyInvitation::query()
        ->where('company_id', $company->id)
        ->where('email', $email)
        ->firstOrFail();

    expect($invitation->token_hash)->toBeString()
        ->toMatch('/^[a-f0-9]{64}$/');

    expect($invitation->expires_at->isFuture())
        ->toBeTrue();

    expect($invitation->expires_at->toDateTimeString())
        ->toBe(now()->addDays(7)->toDateTimeString());

    Notification::assertSentOnDemand(
        CompanyInvitationNotification::class,
        function ($notification, $channels, $notifiable) use ($email) {
            return in_array('mail', $channels)
                && $notifiable->routes['mail'] === $email;
        }
    );
})->with([
    'owner' => CompanyRole::Owner,
    'admin' => CompanyRole::Admin,
]);

test('a company member cannot invite a new member', function () {
    Notification::fake();

    $company = Company::factory()->create();
    $user = User::factory()->create();

    $company->users()->attach($user->id, ['role' => CompanyRole::Member->value]);

    $email = 'new-member@example.com';

    $this->actingAs($user)
        ->post(route('companies.invitations.store', [
            'company' => $company->slug,
        ]), [
            'email' => $email,
        ])->assertForbidden();

    $this->assertDatabaseCount('company_invitations', 0);

    Notification::assertNothingSent();
});

test('owning another company does not allow inviting its members', function () {
    Notification::fake();

    $user = User::factory()->create();
    $ownedCompany = Company::factory()->create();
    $otherCompany = Company::factory()->create();

    $ownedCompany->users()->attach($user->id, ['role' => CompanyRole::Owner->value]);

    $this->actingAs($user)
        ->post(route('companies.invitations.store', [
            'company' => $otherCompany->slug,
        ]), [
            'email' => 'new-member@example.com',
        ])
        ->assertForbidden();

    $this->assertDatabaseCount('company_invitations', 0);

    Notification::assertNothingSent();
});

test('guests cannot invite company members', function () {
    Notification::fake();

    $company = Company::factory()->create();

    $this->post(route('companies.invitations.store', [
        'company' => $company->slug,
    ]), [
        'email' => 'new-member@example.com',
    ])->assertRedirect(route('login'));

    $this->assertDatabaseCount('company_invitations', 0);

    Notification::assertNothingSent();
});

test('an invitation requires a valid email address', function ($email) {
    Notification::fake();

    $company = Company::factory()->create();
    $user = User::factory()->create();

    $company->users()->attach($user->id, ['role' => CompanyRole::Owner->value]);

    $this->actingAs($user)
        ->post(route('companies.invitations.store', [
            'company' => $company->slug,
        ]), [
            'email' => $email,
        ])->assertSessionHasErrors('email');

    $this->assertDatabaseCount('company_invitations', 0);

    Notification::assertNothingSent();
})->with([
    'null email' => null,
    'empty email' => '',
    'invalid email' => 'invalid-email',
    'email too long' => str_repeat('a', 256).'@example.com',
]);

test('existing company members cannot be invited again', function () {
    Notification::fake();

    $company = Company::factory()->create();
    $owner = User::factory()->create();
    $member = User::factory()->create();

    $company->users()->attach([
        $owner->id => ['role' => CompanyRole::Owner->value],
        $member->id => ['role' => CompanyRole::Member->value],
    ]
    );

    $this->actingAs($owner)
        ->post(route('companies.invitations.store', [
            'company' => $company->slug,
        ]), [
            'email' => $member->email,
        ])->assertSessionHasErrors();

    $this->assertDatabaseCount('company_invitations', 0);

    Notification::assertNothingSent();
});

test('a user belonging to another company can be invited', function () {
    Notification::fake();

    $company = Company::factory()->create();
    $otherCompany = Company::factory()->create();

    $owner = User::factory()->create();
    $member = User::factory()->create();

    $company->users()->attach($owner->id, ['role' => CompanyRole::Owner->value]);
    $otherCompany->users()->attach($member->id, ['role' => CompanyRole::Member->value]);

    $this->actingAs($owner)
        ->post(route('companies.invitations.store', [
            'company' => $company->slug,
        ]), [
            'email' => $member->email,
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('companies.members.index', [
            'company' => $company->slug,
        ]));

    $this->assertDatabasehas('company_invitations', [
        'company_id' => $company->id,
        'invited_by' => $owner->id,
        'email' => $member->email,
    ]);

    Notification::assertSentOnDemand(
        CompanyInvitationNotification::class,
    );
});

test('invitation email is normalized to lowercase', function () {
    Notification::fake();

    $company = Company::factory()->create();
    $owner = User::factory()->create();

    $company->users()->attach($owner->id, ['role' => CompanyRole::Owner->value]);

    $this->actingAs($owner)
        ->post(route('companies.invitations.store', [
            'company' => $company->slug,
        ]), ['email' => 'Ana@Example.COM'])
        ->assertSessionHasNoErrors();

    $this->assertDatabaseHas('company_invitations', [
        'company_id' => $company->id,
        'email' => 'ana@example.com',
    ]);

    Notification::assertSentOnDemand(
        CompanyInvitationNotification::class,
        function ($notification, $channel, $notifiable) {
            return $notifiable->routes['mail'] === 'ana@example.com';
        }
    );
});

test('resending an invitation updates the existing invitation', function () {
    $this->freezeTime();

    Notification::fake();

    $company = Company::factory()->create();
    $owner = User::factory()->create();

    $company->users()->attach($owner->id, [
        'role' => CompanyRole::Owner->value,
    ]);

    $email = 'ana@example.com';

    // First invitation
    $this->actingAs($owner)
        ->post(route('companies.invitations.store', [
            'company' => $company->slug,
        ]), [
            'email' => $email,
        ])->assertSessionHasNoErrors();

    $firstInvitation = CompanyInvitation::query()
        ->where('company_id', $company->id)
        ->where('email', $email)
        ->firstOrFail();

    // Two days later
    $this->travel(2)->days();

    // Second invitation
    $this->actingAs($owner)
        ->post(route('companies.invitations.store', [
            'company' => $company->slug,
        ]), [
            'email' => $email,
        ])
        ->assertSessionHasNoErrors();

    //    $secondInvitation = CompanyInvitation::query()
    //        ->where('company_id', $company->id)
    //        ->where('email', $email)
    //        ->firstOrFail();

    $secondInvitation = $firstInvitation->fresh();

    $this->assertDatabaseCount('company_invitations', 1);

    expect($secondInvitation->id)->toBe($firstInvitation->id);

    expect($secondInvitation->token_hash)->not->toBe($firstInvitation->token_hash);

    expect($secondInvitation->expires_at->toDateTimeString())
        ->toBe(now()->addDays(7)->toDateTimeString());

    expect($secondInvitation->expires_at->gt($firstInvitation->expires_at))
        ->toBeTrue();

    Notification::assertSentOnDemand(
        CompanyInvitationNotification::class,
        2
    );
});

test('invitation url contains a token matching the stored hash', function () {
    Notification::fake();

    $company = Company::factory()->create();
    $owner = User::factory()->create();

    $company->users()->attach($owner->id, ['role' => CompanyRole::Owner->value]);

    $email = 'ana@example.com';

    $this->actingAs($owner)
        ->post(route('companies.invitations.store', [
            'company' => $company->slug,
        ]), [
            'email' => $email,
        ])->assertSessionHasNoErrors();

    $invitation = CompanyInvitation::query()
        ->where('company_id', $company->id)
        ->where('email', $email)
        ->firstOrFail();

    Notification::assertSentOnDemand(
        CompanyInvitationNotification::class,
        function ($notification, $channel, $notifiable) use ($invitation) {
            $url = $notification->invitationUrl;

            $path = parse_url($url, PHP_URL_PATH);

            $token = basename($path);

            expect($token)->toMatch('/^[A-Za-z0-9]{64}$/');

            expect(hash('sha256', $token))->toBe($invitation->token_hash);

            expect($token)->not->toBe($invitation->token_hash);

            return true;
        }
    );
});
