<?php

namespace Database\Seeders;

use App\Models\Artwork;
use App\Models\PortfolioSection;
use Illuminate\Database\Seeder;

class PortfolioSeeder extends Seeder
{
    public function run(): void
    {
        $sections = [
            [
                'heading' => 'Empezar por la materia',
                'body' => "Texto de muestra para editar desde el admin.\n\nTodo empieza en el taller: la tinta, el papel hecho a mano, el lienzo imprimado. Antes que un tema, hay un material que pide una imagen.",
                'artwork_slug' => 'futbolista-nocturno',
                'position' => 1,
            ]
        ];

        foreach ($sections as $section) {
            PortfolioSection::query()->updateOrCreate(
                ['heading' => $section['heading']],
                [
                    'body' => $section['body'],
                    'artwork_id' => $section['artwork_slug']
                        ? Artwork::query()->where('slug', $section['artwork_slug'])->value('id')
                        : null,
                    'position' => $section['position'],
                    'published_at' => now(),
                ],
            );
        }
    }
}
