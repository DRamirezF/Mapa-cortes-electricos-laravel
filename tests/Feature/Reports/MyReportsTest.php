<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use App\Enums\OutageStatus;
use App\Livewire\Reports\Index;
use App\Models\Outage;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

final class MyReportsTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_index_page_loads(): void
    {
        Livewire::actingAs(User::factory()->create())
            ->test(Index::class)
            ->assertOk();
    }

    public function test_my_reports_are_paginated(): void
    {
        $user = User::factory()->create();

        Outage::factory()->count(11)->for($user)->create();
        Outage::factory()->count(2)->create();

        $firstPage = $this->actingAs($user)->get(route('reports.index'))->assertOk();
        $secondPage = $this->actingAs($user)->get(route('reports.index', ['page' => 2]))->assertOk();

        $this->assertSame(10, substr_count((string) $firstPage->getContent(), 'data-outage-row'));
        $this->assertSame(1, substr_count((string) $secondPage->getContent(), 'data-outage-row'));
    }

    public function test_the_listing_shows_the_three_states(): void
    {
        $user = User::factory()->create();

        Outage::factory()->for($user)->active()->create();
        Outage::factory()->for($user)->expired()->create();
        Outage::factory()->for($user)->closed()->create();

        Livewire::actingAs($user)
            ->test(Index::class)
            ->assertSee('Vigente')
            ->assertSee('Vencido')
            ->assertSee('Cerrado');
    }

    public function test_the_empty_state_is_visible_without_reports(): void
    {
        Livewire::actingAs(User::factory()->create())
            ->test(Index::class)
            ->assertSee('Todavía no tienes reportes')
            ->assertSeeHtml('data-empty-cta');
    }

    public function test_the_listing_runs_a_fixed_number_of_outage_queries(): void
    {
        $user = User::factory()->create();

        Outage::factory()->count(3)->for($user)->create();

        $queries = [];

        DB::listen(function (QueryExecuted $query) use (&$queries): void {
            $queries[] = $query->sql;
        });

        Livewire::actingAs($user)->test(Index::class);

        $outageQueries = array_filter(
            $queries,
            fn (string $sql): bool => str_contains($sql, 'from "outages"'),
        );

        // Two queries on outages: the paginator's count plus its select
        // (D120: no N+1 with preventLazyLoading active).
        $this->assertCount(2, $outageQueries);
    }

    public function test_the_rows_keep_their_key_after_removing_one(): void
    {
        $user = User::factory()->create();

        $outages = Outage::factory()->count(3)->for($user)->create();

        $component = Livewire::actingAs($user)->test(Index::class);

        $outages[1]->delete();

        $component
            ->call('$refresh')
            ->assertSeeHtml('wire:key="outage-'.$outages[0]->id.'"')
            ->assertSeeHtml('wire:key="outage-'.$outages[2]->id.'"')
            ->assertDontSeeHtml('wire:key="outage-'.$outages[1]->id.'"');
    }

    public function test_until_closed_uses_the_exact_literal(): void
    {
        $user = User::factory()->create();

        Outage::factory()->for($user)->untilClosed()->create();

        Livewire::actingAs($user)
            ->test(Index::class)
            ->assertSee('hasta que se cierre');
    }

    public function test_closing_from_the_listing_sets_the_closed_state(): void
    {
        $user = User::factory()->create();

        $outage = Outage::factory()->for($user)->create();

        // The row re-renders in the same request: unset($this->outages) invalidates
        // the computed (a stale row would still read "Vigente").
        Livewire::actingAs($user)
            ->test(Index::class)
            ->call('close', $outage->id)
            ->assertHasNoErrors()
            ->assertSee('Cerrado')
            ->assertDontSee('Vigente')
            ->assertSee('La electricidad ha vuelto');

        $outage->refresh();

        $this->assertSame(OutageStatus::Closed, $outage->status);
        $this->assertNotNull($outage->closed_at);
    }

    public function test_closing_is_idempotent(): void
    {
        $user = User::factory()->create();

        $closedAt = now()->subHour()->startOfSecond();
        $outage = Outage::factory()->for($user)->closed()->create(['closed_at' => $closedAt]);

        Livewire::actingAs($user)
            ->test(Index::class)
            ->call('close', $outage->id)
            ->assertHasNoErrors();

        $this->assertTrue($outage->refresh()->closed_at->equalTo($closedAt));
    }

    public function test_an_expired_report_cannot_be_closed(): void
    {
        $user = User::factory()->create();

        $outage = Outage::factory()->for($user)->expired()->create();

        Livewire::actingAs($user)
            ->test(Index::class)
            ->call('close', $outage->id)
            ->assertHasErrors('close');

        $this->assertSame(OutageStatus::Active, $outage->refresh()->status);
        $this->assertNull($outage->closed_at);
    }

    public function test_an_active_row_shows_both_the_edit_and_close_actions(): void
    {
        $user = User::factory()->create();
        $outage = Outage::factory()->for($user)->active()->create();

        // An active report can be edited and closed from the same row.
        Livewire::actingAs($user)
            ->test(Index::class)
            ->assertSee('Editar')
            ->assertSee('La electricidad ha vuelto')
            ->assertSeeHtml('href="'.route('reports.edit', $outage).'"')
            // Edit is a text link, not a button.
            ->assertSeeHtml('class="text-sm text-text-muted hover:text-text underline-offset-4 hover:underline">Editar</a>')
            // Close keeps its per-row loading target and the secondary style.
            ->assertSeeHtml('wire:target="close(\''.$outage->id.'\')"')
            ->assertSeeHtml('border border-border bg-bg font-medium text-text hover:bg-accent-soft');
    }

    public function test_the_edit_link_only_appears_for_active_reports(): void
    {
        $user = User::factory()->create();

        $active = Outage::factory()->for($user)->active()->create();
        $expired = Outage::factory()->for($user)->expired()->create();
        $closed = Outage::factory()->for($user)->closed()->create();

        Livewire::actingAs($user)
            ->test(Index::class)
            ->assertSeeHtml('href="'.route('reports.edit', $active).'"')
            ->assertDontSeeHtml('href="'.route('reports.edit', $expired).'"')
            ->assertDontSeeHtml('href="'.route('reports.edit', $closed).'"');
    }

    public function test_a_user_cannot_close_another_users_report(): void
    {
        $owner = User::factory()->create();
        $intruder = User::factory()->create();

        $outage = Outage::factory()->for($owner)->create();

        Livewire::actingAs($intruder)
            ->test(Index::class)
            ->call('close', $outage->id)
            ->assertForbidden();

        $this->assertSame(OutageStatus::Active, $outage->refresh()->status);
        $this->assertNull($outage->closed_at);
    }
}
