<?php

use Filament\Facades\Filament;
use Slakbal\TenancyFoundation\Actions\Tenant\AddTenantOwner;
use Slakbal\TenancyFoundation\Actions\Tenant\CreateTenant;
use Slakbal\TenancyFoundation\Actions\Tenant\RemoveTenantOwner;
use Slakbal\TenancyFoundation\Enums\Authorisation\AdminPermissions;
use Slakbal\TenancyFoundation\Enums\Authorisation\AdminRoles;
use Slakbal\TenancyFoundation\Enums\Authorisation\TenantRoles;
use Slakbal\TenancyFoundation\Models\Admin;
use Slakbal\TenancyFoundation\Models\User;

beforeEach(function () {
    $this->owner = User::factory()->create();
    $this->tenant = app(CreateTenant::class)->handle(['name' => 'Acme', ...tenantAddress('acme')], $this->owner);

    $this->member = User::factory()->create();
    $this->tenant->members()->attach($this->member->getKey(), ['is_owner' => false, 'is_default_tenant' => true]);

    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::bootCurrentPanel();
    setPermissionsTeamId(Admin::PERMISSIONS_TEAM_ID);
});

test('an admin cannot delete a sole tenant owner but can delete other users', function (array $grants) {
    $admin = adminWithAccess(...$grants);

    expect($admin->can('delete', $this->owner))->toBeFalse()
        ->and($admin->can('forceDelete', $this->owner))->toBeFalse()
        ->and($admin->can('delete', $this->member))->toBeTrue()
        ->and($admin->can('forceDelete', $this->member))->toBeTrue();
})->with([
    'super admin' => [[AdminRoles::SUPER_ADMIN]],
    'admin with the delete permissions' => [[AdminPermissions::USER_DELETE, AdminPermissions::USER_FORCE_DELETE]],
]);

test('an admin can delete the former owner once another owner was added and they were removed', function () {
    $admin = adminWithAccess(AdminRoles::SUPER_ADMIN);

    app(AddTenantOwner::class)->handle($this->tenant, $this->member);
    app(RemoveTenantOwner::class)->handle($this->tenant, $this->owner);
    setPermissionsTeamId(Admin::PERMISSIONS_TEAM_ID);

    expect($admin->can('delete', $this->owner))->toBeTrue();
});

test('a removed owner gets the admin role by default and the configured role when owner_removed_role is set', function (?string $configured, TenantRoles $expected) {
    if ($configured !== null) {
        config(['tenancy-foundation.owner_removed_role' => $configured]);
    }

    app(AddTenantOwner::class)->handle($this->tenant, $this->member);
    app(RemoveTenantOwner::class)->handle($this->tenant, $this->owner);

    setPermissionsTeamId($this->tenant->getKey());
    $this->owner->unsetRelation('roles');

    expect($this->owner->hasRole($expected))->toBeTrue()
        ->and($this->owner->hasRole(TenantRoles::OWNER))->toBeFalse();
})->with([
    'default' => [null, TenantRoles::ADMIN],
    'customer' => ['customer', TenantRoles::CUSTOMER],
]);
