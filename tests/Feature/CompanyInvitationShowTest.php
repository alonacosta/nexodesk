<?php

use App\Enums\CompanyRole;
use App\Models\Company;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('a user can view a valid company invitation', function () {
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
        ->get(route('invitations.show', ['token' => $token]));

    // Assert
    $response
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('invitations/Show')
            ->where('companyName', $company->name)
            ->where('token', $token)
        );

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
        'token_hash' => hash('sha256', $token),
    ]);
});

test('a user cannot view an expired company invitation', function () {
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
        'expires_at' => now()->subDays(3),
    ]);

    // Act
    $response = $this->actingAs($invitedUser)
        ->get(route('invitations.show', ['token' => $token]));

    // Assert
    $response->assertNotFound();

    $this->assertDatabaseHas('company_user', [
        'company_id' => $company->id,
        'user_id' => $owner->id,
        'role' => CompanyRole::Owner->value,
    ]);

    $this->assertDatabaseMissing('company_user', [
        'company_id' => $company->id,
        'user_id' => $invitedUser->id,
    ]);

    $this->assertDatabaseHas('company_invitations', [
        'company_id' => $company->id,
        'email' => $invitedUser->email,
        'token_hash' => hash('sha256', $token),
    ]);
});

test('a user cannot view a company invitation with an invalid token', function () {
    // Arrange
    $company = Company::factory()->create();
    $owner = User::factory()->create();

    $company->users()->attach($owner->id, ['role' => CompanyRole::Owner->value]);

    $invitedUser = User::factory()->create([
        'email' => 'new-member@example.com',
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
        ->get(route('invitations.show', ['token' => $invalidToken]));

    // Assert
    $response->assertNotFound();

    $this->assertDatabaseHas('company_user', [
        'company_id' => $company->id,
        'user_id' => $owner->id,
        'role' => CompanyRole::Owner->value,
    ]);

    $this->assertDatabaseMissing('company_user', [
        'company_id' => $company->id,
        'user_id' => $invitedUser->id,
    ]);

    $this->assertDatabaseHas('company_invitations', [
        'company_id' => $company->id,
        'email' => $invitedUser->email,
        'token_hash' => hash('sha256', $token),
    ]);
});

test('a user cannot view a company invitation sent to another user', function () {
    // Arrange
    $company = Company::factory()->create();
    $owner = User::factory()->create();

    $company->users()->attach($owner->id, ['role' => CompanyRole::Owner->value]);

    $invitedUser = User::factory()->create([
        'email' => 'new-member@example.com',
    ]);
    $otherUser = User::factory()->create([
        'email' => 'other-user@example.com',
    ]);

    $token = Str::random(64);

    $company->invitations()->create([
        'invited_by' => $owner->id,
        'email' => $invitedUser->email,
        'token_hash' => hash('sha256', $token),
        'expires_at' => now()->addDays(7),
    ]);

    // Act
    $response = $this->actingAs($otherUser)
        ->get(route('invitations.show', ['token' => $token]));

    // Assert
    $response->assertForbidden();

    $this->assertDatabaseHas('company_user', [
        'company_id' => $company->id,
        'user_id' => $owner->id,
        'role' => CompanyRole::Owner->value,
    ]);

    $this->assertDatabaseMissing('company_user', [
        'company_id' => $company->id,
        'user_id' => $invitedUser->id,
    ]);

    $this->assertDatabaseMissing('company_user', [
        'company_id' => $company->id,
        'user_id' => $otherUser->id,
    ]);

    $this->assertDatabaseHas('company_invitations', [
        'company_id' => $company->id,
        'email' => $invitedUser->email,
        'token_hash' => hash('sha256', $token),
    ]);
});

test('a guest cannot view a company invitation', function () {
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
    $response = $this->get(route('invitations.show', ['token' => $token]));

    // Assert
    $response->assertRedirect(route('login'));
    $response->assertSessionHas('url.intended', route('invitations.show', ['token' => $token]));

    $this->assertGuest();

    $this->assertDatabaseCount('company_user', 1);

    $this->assertDatabaseHas('company_user', [
        'company_id' => $company->id,
        'user_id' => $owner->id,
        'role' => CompanyRole::Owner->value,
    ]);
    $this->assertDatabaseMissing('company_user', [
        'company_id' => $company->id,
        'user_id' => $invitedUser->id,
    ]);
    $this->assertDatabaseHas('company_invitations', [
        'company_id' => $company->id,
        'email' => $invitedUser->email,
        'token_hash' => hash('sha256', $token),
    ]);
});

test('a user can view a company invitation regardless of email case', function () {
    // Arrange
    $company = Company::factory()->create();
    $owner = User::factory()->create();

    $company->users()->attach($owner->id, ['role' => CompanyRole::Owner->value]);

    $invitedUser = User::factory()->create([
        'email' => 'New-Member@example.com',
    ]);

    $email = 'new-member@example.com';

    $token = Str::random(64);

    $company->invitations()->create([
        'invited_by' => $owner->id,
        'email' => $email,
        'token_hash' => hash('sha256', $token),
        'expires_at' => now()->addDays(7),
    ]);

    expect($invitedUser->fresh()->email)
        ->toBe('New-Member@example.com');

    // Act
    $response = $this->actingAs($invitedUser)
        ->get(route('invitations.show', ['token' => $token]));

    // Assert
    $response
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('invitations/Show')
            ->where('companyName', $company->name)
            ->where('token', $token)
        );

    $this->assertDatabaseHas('company_user', [
        'company_id' => $company->id,
        'user_id' => $owner->id,
        'role' => CompanyRole::Owner->value,
    ]);
    $this->assertDatabaseMissing('company_user', [
        'company_id' => $company->id,
        'user_id' => $invitedUser->id,
    ]);
    $this->assertDatabaseHas('company_invitations', [
        'company_id' => $company->id,
        'email' => $email,
        'token_hash' => hash('sha256', $token),
    ]);
});

test('a user cannot view an already accepted company invitation', function () {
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
    $acceptResponse = $this->actingAs($invitedUser)
        ->post(route('invitations.accept', ['token' => $token]));

    $acceptResponse->assertSessionHasNoErrors();
    $acceptResponse->assertRedirect(route('companies.show',
        ['company' => $company->slug]));

    $response = $this
        ->get(route('invitations.show', ['token' => $token]));

    // Assert
    $response->assertNotFound();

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
