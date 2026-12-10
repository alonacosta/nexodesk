<?php

use App\Enums\CompanyRole;
use App\Models\Company;
use App\Models\User;
use Illuminate\Support\Str;

test('a user can accept a valid company invitation', function () {
    // Arrange
    $company = Company::factory()->create();
    $owner = User::factory()->create();

    $company->users()->attach($owner->id, ['role' => CompanyRole::Owner->value]);

    $invitedUser = User::factory()->create([
        'email' => 'new-member@example.com',
    ]);

    $token = Str::random(64);

    $company->invitations()->create([
        'invited_by' => $owner->id,
        'email' => $invitedUser->email,
        'token_hash' => hash('sha256', $token),
        'expires_at' => now()->addDays(7),
    ]);

    // Act
    $response = $this->actingAs($invitedUser)
        ->post(route('invitations.accept', ['token' => $token]));

    // Assert
    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('companies.show', ['company' => $company->slug]));

    $this->assertDatabaseHas('company_user', [
        'company_id' => $company->id,
        'user_id' => $invitedUser->id,
        'role' => CompanyRole::Member->value,
    ]);

    $this->assertDatabaseHas('company_user', [
        'company_id' => $company->id,
        'user_id' => $owner->id,
        'role' => CompanyRole::Owner->value,
    ]);

    $this->assertDatabaseMissing('company_invitations', [
        'company_id' => $company->id,
        'email' => $invitedUser->email,
    ]);
});

test('a user cannot accept an expired company invitation', function () {
    // Arrange
    $company = Company::factory()->create();
    $owner = User::factory()->create();

    $company->users()->attach($owner->id, ['role' => CompanyRole::Owner->value]);

    $token = Str::random(64);

    $invitedUser = User::factory()->create([
        'email' => 'new-member@examplo.com',
    ]);

    $company->invitations()->create([
        'invited_by' => $owner->id,
        'email' => $invitedUser->email,
        'token_hash' => hash('sha256', $token),
        'expires_at' => now()->subDays(7),
    ]);

    // Act
    $response = $this->actingAs($invitedUser)
        ->post(route('invitations.accept', ['token' => $token]));

    // Assert
    $response
        ->assertNotFound();

    $this->assertDatabaseMissing('company_user', [
        'company_id' => $company->id,
        'user_id' => $invitedUser->id,
    ]);

    $this->assertDatabaseHas('company_user', [
        'company_id' => $company->id,
        'user_id' => $owner->id,
        'role' => CompanyRole::Owner->value,
    ]);

    $this->assertDatabaseHas('company_invitations', [
        'company_id' => $company->id,
        'email' => $invitedUser->email,
    ]);
});

test('a user cannot accept a company invitation with an invalid token', function () {
    // Arrange
    $company = Company::factory()->create();
    $owner = User::factory()->create();

    $company->users()->attach($owner->id, ['role' => CompanyRole::Owner->value]);

    $invitedUser = User::factory()->create([
        'email' => 'new-member@gmail.com',
    ]);

    $token = Str::random(64);
    $invalidToken = Str::random(64);

    $company->invitations()->create([
        'invited_by' => $owner->id,
        'email' => $invitedUser->email,
        'token_hash' => hash('sha256', $token),
        'expires_at' => now()->addDays(7),
    ]);

    // Act
    $response = $this->actingAs($invitedUser)
        ->post(route('invitations.accept', ['token' => $invalidToken]));

    // Assert
    $response
        ->assertNotFound();

    $this->assertDatabaseMissing('company_user', [
        'company_id' => $company->id,
        'user_id' => $invitedUser->id,
    ]);

    $this->assertDatabaseHas('company_user', [
        'company_id' => $company->id,
        'user_id' => $owner->id,
        'role' => CompanyRole::Owner->value,
    ]);

    $this->assertDatabaseHas('company_invitations', [
        'company_id' => $company->id,
        'email' => $invitedUser->email,
    ]);
});

test('a user cannot accept a company invitation sent to another user', function () {
    // Arrange
    $company = Company::factory()->create();
    $owner = User::factory()->create();

    $company->users()->attach($owner->id, ['role' => CompanyRole::Owner->value]);

    $invitedUser = User::factory()->create([
        'email' => 'new-member@gmail.com',
    ]);

    $wrongUser = User::factory()->create([
        'email' => 'wrong-member@gmail.com',
    ]);

    $token = Str::random(64);

    $company->invitations()->create([
        'invited_by' => $owner->id,
        'email' => $invitedUser->email,
        'token_hash' => hash('sha256', $token),
        'expires_at' => now()->addDays(7),
    ]);

    // Act
    $response = $this->actingAs($wrongUser)
        ->post(route('invitations.accept', ['token' => $token]));

    // Assert
    $response
        ->assertForbidden();

    $this->assertDatabaseMissing('company_user', [
        'company_id' => $company->id,
        'user_id' => $wrongUser->id,
    ]);

    $this->assertDatabaseMissing('company_user', [
        'company_id' => $company->id,
        'user_id' => $invitedUser->id,
    ]);

    $this->assertDatabaseHas('company_user', [
        'company_id' => $company->id,
        'user_id' => $owner->id,
        'role' => CompanyRole::Owner->value,
    ]);

    $this->assertDatabaseHas('company_invitations', [
        'company_id' => $company->id,
        'email' => $invitedUser->email,
    ]);
});

test('a guest cannot accept a company invitation', function () {
    // Arrange
    $company = Company::factory()->create();
    $owner = User::factory()->create();

    $company->users()->attach($owner->id, ['role' => CompanyRole::Owner->value]);

    $mail = 'new-member@example.com';

    $token = Str::random(64);

    $company->invitations()->create([
        'invited_by' => $owner->id,
        'email' => $mail,
        'token_hash' => hash('sha256', $token),
        'expires_at' => now()->addDays(7),
    ]);

    // Act
    $response = $this->post(route('invitations.accept', ['token' => $token]));

    // Assert
    $response
        ->assertRedirect(route('login'));

    $this->assertGuest();

    $this->assertDatabaseCount('company_user', 1);

    $this->assertDatabaseHas('company_user', [
        'company_id' => $company->id,
        'user_id' => $owner->id,
        'role' => CompanyRole::Owner->value,
    ]);

    $this->assertDatabaseHas('company_invitations', [
        'company_id' => $company->id,
        'email' => $mail,
    ]);
});

test('a user cannot accept the same company invitation twice', function () {
    // Arrange
    $company = Company::factory()->create();
    $owner = User::factory()->create();

    $company->users()->attach($owner->id, ['role' => CompanyRole::Owner->value]);

    $invitedUser = User::factory()->create([
        'email' => 'new-member@gmail.com',
    ]);

    $token = Str::random(64);

    $company->invitations()->create([
        'invited_by' => $owner->id,
        'email' => $invitedUser->email,
        'token_hash' => hash('sha256', $token),
        'expires_at' => now()->addDays(7),
    ]);

    // Act
    $firstResponse = $this->actingAs($invitedUser)
        ->post(route('invitations.accept', ['token' => $token]));

    $secondResponse = $this->post(
        route('invitations.accept', ['token' => $token])
    );

    // Assert
    $firstResponse->assertRedirect(route('companies.show', ['company' => $company->slug]));
    $secondResponse->assertNotFound();

    $this->assertDatabaseCount('company_user', 2);

    $this->assertDatabaseHas('company_user', [
        'company_id' => $company->id,
        'user_id' => $owner->id,
        'role' => CompanyRole::Owner->value,
    ]);

    $this->assertDatabaseHas('company_user', [
        'company_id' => $company->id,
        'user_id' => $invitedUser->id,
        'role' => CompanyRole::Member->value,
    ]);

    $this->assertDatabaseMissing('company_invitations', [
        'company_id' => $company->id,
        'email' => $invitedUser->email,
    ]);
});

test('accepting a company invitation preserves an existing member role', function () {
    // Arrange
    $company = Company::factory()->create();
    $owner = User::factory()->create();
    $invitedUser = User::factory()->create([
        'email' => 'new-member@example.com',
    ]);

    $company->users()->attach([
        $owner->id => ['role' => CompanyRole::Owner->value],
        $invitedUser->id => ['role' => CompanyRole::Admin->value],
    ]);

    $token = Str::random(64);

    $company->invitations()->create([
        'invited_by' => $owner->id,
        'email' => $invitedUser->email,
        'token_hash' => hash('sha256', $token),
        'expires_at' => now()->addDays(7),
    ]);

    // Act
    $response = $this->actingAs($invitedUser)
        ->post(route('invitations.accept', ['token' => $token]));

    // Assert
    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('companies.show', ['company' => $company->slug]));

    $this->assertDatabaseCount('company_user', 2);

    $this->assertDatabaseHas('company_user', [
        'company_id' => $company->id,
        'user_id' => $owner->id,
        'role' => CompanyRole::Owner->value,
    ]);

    $this->assertDatabaseHas('company_user', [
        'company_id' => $company->id,
        'user_id' => $invitedUser->id,
        'role' => CompanyRole::Admin->value,
    ]);

    $this->assertDatabaseMissing('company_invitations', [
        'company_id' => $company->id,
        'email' => $invitedUser->email,
    ]
    );
});

test('a user can accept a company invitation regardless of email case', function () {
    // Arrange
    $company = Company::factory()->create();
    $owner = User::factory()->create();

    $company->users()->attach($owner->id, ['role' => CompanyRole::Owner->value]);

    $invitedUser = User::factory()->create([
        'email' => 'New-member@Example.com',
    ]);

    $token = Str::random(64);

    $email = 'new-member@example.com';

    $company->invitations()->create([
        'invited_by' => $owner->id,
        'email' => $email,
        'token_hash' => hash('sha256', $token),
        'expires_at' => now()->addDays(7),
    ]);

    expect($invitedUser->fresh()->email)
        ->toBe('New-member@Example.com');

    // Act
    $response = $this->actingAs($invitedUser)
        ->post(route('invitations.accept', ['token' => $token]));

    // Assert
    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('companies.show', ['company' => $company->slug]));

    $this->assertDatabaseHas('company_user', [
        'company_id' => $company->id,
        'user_id' => $invitedUser->id,
        'role' => CompanyRole::Member->value,
    ]);

    $this->assertDatabaseHas('company_user', [
        'company_id' => $company->id,
        'user_id' => $owner->id,
        'role' => CompanyRole::Owner->value,
    ]);

    $this->assertDatabaseMissing('company_invitations', [
        'company_id' => $company->id,
        'email' => $email,
    ]);
});
