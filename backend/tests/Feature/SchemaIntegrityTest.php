<?php

use App\Enums\PointEvent;
use App\Enums\PointTransactionType;
use App\Enums\RoleSlug;
use App\Models\Barangay;
use App\Models\EcoPointTransaction;
use App\Models\EnvironmentalConcern;
use App\Models\MenroOffice;
use App\Models\Municipality;
use App\Models\PointRule;
use App\Models\Role;
use App\Models\RoleAssignment;
use App\Models\User;
use Illuminate\Database\QueryException;

it('rejects a report whose barangay belongs to another municipality', function () {
    $gloria = Municipality::factory()->create();
    $otherBarangay = Barangay::factory()->create();

    EnvironmentalConcern::factory()->inMunicipality($gloria)->create([
        'barangay_id' => $otherBarangay->id,
    ]);
})->throws(QueryException::class);

it('accepts a report whose barangay belongs to its municipality', function () {
    $barangay = Barangay::factory()->create();

    $concern = EnvironmentalConcern::factory()->inBarangay($barangay)->create();

    expect($concern->barangay_id)->toBe($barangay->id)
        ->and($concern->reference)->toStartWith('ECO-');
});

it('rejects a resident barangay outside the resident municipality', function () {
    $municipality = Municipality::factory()->create();
    $otherBarangay = Barangay::factory()->create();

    User::factory()->create([
        'municipality_id' => $municipality->id,
        'barangay_id' => $otherBarangay->id,
    ]);
})->throws(QueryException::class);

it('allows only one MENRO office per municipality', function () {
    $office = MenroOffice::factory()->create();

    MenroOffice::factory()->create(['municipality_id' => $office->municipality_id]);
})->throws(QueryException::class);

it('rejects duplicate barangay names within a municipality', function () {
    $barangay = Barangay::factory()->create();

    Barangay::factory()->create(['municipality_id' => $barangay->municipality_id, 'name' => $barangay->name]);
})->throws(QueryException::class);

it('rejects a duplicate platform role assignment', function () {
    $user = User::factory()->create();
    $role = Role::for(RoleSlug::SystemAdmin);

    RoleAssignment::query()->create(['user_id' => $user->id, 'role_id' => $role->id]);
    RoleAssignment::query()->create(['user_id' => $user->id, 'role_id' => $role->id]);
})->throws(QueryException::class);

it('allows the same office role in different offices', function () {
    $user = User::factory()->create();
    [$first, $second] = MenroOffice::factory()->count(2)->create();

    $user->assignRole(RoleSlug::MenroStaff, $first);
    $user->assignRole(RoleSlug::MenroStaff, $second);
    $user->assignRole(RoleSlug::MenroStaff, $second);

    expect($user->roleAssignments()->count())->toBe(2)
        ->and($user->officeIdsFor(RoleSlug::MenroStaff))->toEqualCanonicalizing([$first->id, $second->id]);
});

it('rejects a duplicate platform default point rule', function () {
    PointRule::query()->create(['event' => PointEvent::ReportVerified, 'points' => 25]);
    PointRule::query()->create(['event' => PointEvent::ReportVerified, 'points' => 30]);
})->throws(QueryException::class);

it('rejects a second ledger entry for the same source event', function () {
    $user = User::factory()->create();
    $entry = [
        'user_id' => $user->id,
        'points' => 25,
        'type' => PointTransactionType::ReportVerified,
        'reason' => 'Verified report',
        'idempotency_key' => 'concern:1:verified',
    ];

    EcoPointTransaction::query()->create($entry);
    EcoPointTransaction::query()->create($entry);
})->throws(QueryException::class);

it('refuses to modify a ledger entry', function () {
    $entry = EcoPointTransaction::query()->create([
        'user_id' => User::factory()->create()->id,
        'points' => 25,
        'type' => PointTransactionType::ReportVerified,
        'reason' => 'Verified report',
        'idempotency_key' => 'concern:2:verified',
    ]);

    $entry->update(['points' => 1000]);
})->throws(LogicException::class, 'Point transactions are immutable.');
