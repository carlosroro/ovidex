<?php

namespace App\Providers;

use App\Models\Animal;
use App\Models\Lote;
use App\Models\Material;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Nombres cortos para las relaciones polimórficas (por ejemplo, el
        // dueño de una foto o la ficha de una entrada de la actividad). En la columna ficha_type se guarda "animal" en
        // lugar de "App\Models\Animal", así que mover o renombrar la clase
        // no rompe los datos. "enforce" hace que Laravel dé error si se usa
        // un modelo que no está en esta lista.
        Relation::enforceMorphMap([
            'animal' => Animal::class,
            'lote' => Lote::class,
            'material' => Material::class,
        ]);
    }
}
