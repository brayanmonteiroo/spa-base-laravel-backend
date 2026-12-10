<?php

declare(strict_types=1);

use App\Enums\RoleName;
use App\Models\User;
use OwenIt\Auditing\Models\Audit;

it('bloqueia visitantes de listar auditorias', function (): void {
    $this->getJson('/api/admin/audits')->assertUnauthorized();
});

it('proíbe listar auditorias sem permissão', function (): void {
    $user = User::factory()->withUserRole()->create();

    $this->actingAs($user)
        ->getJson('/api/admin/audits')
        ->assertForbidden();
});

it('lista auditorias para um administrador', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->putJson("/api/admin/users/{$admin->id}", [
            'name' => 'Admin Updated',
            'email' => $admin->email,
            'roles' => [RoleName::Admin->value],
        ])
        ->assertOk();

    expect(Audit::query()->count())->toBeGreaterThan(0);

    $this->actingAs($admin)
        ->getJson('/api/admin/audits')
        ->assertOk()
        ->assertJsonStructure([
            'data' => [
                [
                    'id',
                    'event',
                    'event_label',
                    'auditable_type',
                    'auditable_label',
                    'auditable_id',
                    'user',
                    'ip_address',
                    'created_at',
                ],
            ],
            'links',
            'meta',
        ])
        ->assertJsonMissingPath('data.0.old_values')
        ->assertJsonMissingPath('data.0.new_values')
        ->assertJsonMissingPath('data.0.url')
        ->assertJsonMissingPath('data.0.user_agent');

    $first = $this->actingAs($admin)
        ->getJson('/api/admin/audits')
        ->json('data.0');

    expect($first['event_label'])->toBeIn(['Criado', 'Atualizado', 'Perfis atualizados'])
        ->and($first['auditable_label'])->toBeIn(['Usuário', 'Perfil']);
});

it('mostra detalhes de auditoria para um administrador', function (): void {
    $admin = User::factory()->admin()->create([
        'name' => 'Admin Original',
    ]);

    $this->actingAs($admin)
        ->putJson("/api/admin/users/{$admin->id}", [
            'name' => 'Admin Detail Audit',
            'email' => $admin->email,
            'roles' => [RoleName::Admin->value],
        ])
        ->assertOk();

    $audit = Audit::query()
        ->where('auditable_type', User::class)
        ->where('auditable_id', $admin->id)
        ->where('event', 'updated')
        ->latest('id')
        ->first();

    expect($audit)->not->toBeNull()
        ->and($audit?->old_values)->toMatchArray(['name' => 'Admin Original'])
        ->and($audit?->new_values)->toMatchArray(['name' => 'Admin Detail Audit']);

    $this->actingAs($admin)
        ->getJson("/api/admin/audits/{$audit?->id}")
        ->assertOk()
        ->assertJsonPath('data.event', 'updated')
        ->assertJsonPath('data.event_label', 'Atualizado')
        ->assertJsonPath('data.old_values.name', 'Admin Original')
        ->assertJsonPath('data.new_values.name', 'Admin Detail Audit')
        ->assertJsonStructure([
            'data' => [
                'id',
                'event',
                'event_label',
                'auditable_type',
                'auditable_label',
                'auditable_id',
                'user',
                'ip_address',
                'url',
                'user_agent',
                'old_values',
                'new_values',
                'created_at',
            ],
        ]);
});

it('proíbe ver auditoria sem permissão', function (): void {
    $admin = User::factory()->admin()->create();
    $user = User::factory()->withUserRole()->create();

    $this->actingAs($admin)
        ->putJson("/api/admin/users/{$admin->id}", [
            'name' => 'Admin Forbidden Show',
            'email' => $admin->email,
            'roles' => [RoleName::Admin->value],
        ])
        ->assertOk();

    $auditId = Audit::query()->latest('id')->value('id');

    $this->actingAs($user)
        ->getJson("/api/admin/audits/{$auditId}")
        ->assertForbidden();
});

it('registra auditoria ao criar um usuário', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->postJson('/api/admin/users', [
            'name' => 'Audited User',
            'email' => 'audited@spa-base.test',
            'password' => 'password',
            'password_confirmation' => 'password',
            'roles' => [RoleName::User->value],
        ])
        ->assertCreated();

    $created = User::query()->where('email', 'audited@spa-base.test')->first();

    expect($created)->not->toBeNull()
        ->and(
            Audit::query()
                ->where('auditable_type', User::class)
                ->where('auditable_id', $created?->id)
                ->where('event', 'created')
                ->exists()
        )->toBeTrue()
        ->and(
            Audit::query()
                ->where('auditable_type', User::class)
                ->where('auditable_id', $created?->id)
                ->where('event', 'roles_updated')
                ->exists()
        )->toBeTrue();
});

it('registra auditoria ao alterar perfis do usuário', function (): void {
    $admin = User::factory()->admin()->create();
    $user = User::factory()->withUserRole()->create([
        'email' => 'role-change@spa-base.test',
    ]);

    $this->actingAs($admin)
        ->putJson("/api/admin/users/{$user->id}", [
            'name' => $user->name,
            'email' => $user->email,
            'roles' => [RoleName::Admin->value],
        ])
        ->assertOk();

    $audit = Audit::query()
        ->where('auditable_type', User::class)
        ->where('auditable_id', $user->id)
        ->where('event', 'roles_updated')
        ->latest('id')
        ->first();

    expect($audit)->not->toBeNull()
        ->and($audit?->old_values['roles'] ?? null)->toContain(RoleName::User->value)
        ->and($audit?->new_values['roles'] ?? null)->toContain(RoleName::Admin->value);
});

it('filtra auditorias por evento', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->postJson('/api/admin/users', [
            'name' => 'Audit Filter User',
            'email' => 'audit-filter@spa-base.test',
            'password' => 'password',
            'password_confirmation' => 'password',
            'roles' => [RoleName::User->value],
        ])
        ->assertCreated();

    $events = $this->actingAs($admin)
        ->getJson('/api/admin/audits?event=created&per_page=50')
        ->assertOk()
        ->json('data.*.event');

    expect($events)->not->toBeEmpty()
        ->and(collect($events)->every(fn (string $event): bool => $event === 'created'))->toBeTrue();
});

it('ordena auditorias por data de criação ascendente', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->putJson("/api/admin/users/{$admin->id}", [
            'name' => 'Admin Audit Sort',
            'email' => $admin->email,
            'roles' => [RoleName::Admin->value],
        ])
        ->assertOk();

    $dates = $this->actingAs($admin)
        ->getJson('/api/admin/audits?sort=created_at&direction=asc&per_page=50')
        ->assertOk()
        ->json('data.*.created_at');

    expect($dates)->toBe(collect($dates)->sort()->values()->all());
});

it('usa created_at descendente como ordenação padrão de auditorias', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->putJson("/api/admin/users/{$admin->id}", [
            'name' => 'Admin Audit Default Sort',
            'email' => $admin->email,
            'roles' => [RoleName::Admin->value],
        ])
        ->assertOk();

    $dates = $this->actingAs($admin)
        ->getJson('/api/admin/audits?per_page=50')
        ->assertOk()
        ->json('data.*.created_at');

    expect($dates)->not->toBeEmpty()
        ->and($dates)->toBe(collect($dates)->sortDesc()->values()->all());
});

it('rejeita colunas de ordenação inválidas em auditorias', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->getJson('/api/admin/audits?sort=ip_address')
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['sort']);
});
