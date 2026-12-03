<?php

use App\Filament\Resources\Locations\LocationResource;
use App\Filament\Resources\Locations\Pages\ListLocations;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Resources\Users\UserResource;
use App\Models\Location;
use App\Models\User;
use App\Support\CroatianNoun;
use Filament\Facades\Filament;
use Filament\Resources\RelationManagers\RelationManager;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;

// User request 03.12.2026.: "Dodaj lokacija, dodaj korisnik" → buttons follow Croatian cases.

beforeEach(fn () => $this->actingAs(User::factory()->create()));

it('knows the cases of every resource and relation manager label', function () {
    $labels = collect(Filament::getPanel('admin')->getResources())
        ->map(fn (string $resource) => [$resource::getModelLabel(), $resource::getPluralModelLabel()]);

    collect(File::allFiles(app_path('Filament')))
        ->map(fn ($file) => 'App\\'.str_replace(['/', '.php'], ['\\', ''], $file->getRelativePathname()))
        ->map(fn (string $class) => str_replace('App\\', 'App\\Filament\\', $class))
        ->filter(fn (string $class) => class_exists($class) && is_subclass_of($class, RelationManager::class))
        ->each(function (string $class) use ($labels) {
            $property = fn (string $name) => (new ReflectionProperty($class, $name))->getValue();
            $labels->push([$property('modelLabel'), $property('pluralModelLabel')]);
        });

    foreach ($labels as [$singular, $plural]) {
        expect(CroatianNoun::ACCUSATIVE)->toHaveKey(mb_strtolower($singular))
            ->and(CroatianNoun::GENITIVE_PLURAL)->toHaveKey(mb_strtolower($plural));
    }
});

it('says "Dodaj lokaciju" and "Dodaj korisnika"', function () {
    Livewire::test(ListLocations::class)->assertSee('Dodaj lokaciju')->assertDontSee('Dodaj lokacija');
    Livewire::test(ListUsers::class)->assertSee('Dodaj korisnika')->assertDontSee('Dodaj korisnik ');

    $this->get(LocationResource::getUrl('create'))->assertOk()->assertSee('Dodaj lokaciju');
    $this->get(UserResource::getUrl('create'))->assertOk()->assertSee('Dodaj korisnika');
});

it('uses the genitive plural for an empty table and a colon before record names', function () {
    Livewire::test(ListLocations::class)->assertSee('Nema lokacija')->assertDontSee('Stvori');

    $location = Location::factory()->create(['name' => 'Centar']);

    $this->get(LocationResource::getUrl('edit', ['record' => $location]))->assertOk()->assertSee('Uredi: Centar');
    expect(__('filament-actions::delete.single.modal.heading', ['label' => 'Centar']))->toBe('Obriši: Centar');
});
