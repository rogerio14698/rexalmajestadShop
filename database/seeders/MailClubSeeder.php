<?php

namespace Database\Seeders;

use App\Models\MailClubFaq;
use App\Models\MailClubItem;
use Illuminate\Database\Seeder;

/** Contenido inicial neutro del Mail Club; se edita después desde el panel. No inventa fechas ni plazos. */
class MailClubSeeder extends Seeder
{
    public function run(): void
    {
        if (MailClubItem::query()->doesntExist()) {
            foreach ([
                ['Cartas y textos originales', 'Una carta escrita para ti cada mes.'],
                ['Ilustraciones y postales', 'Piezas impresas con las ilustraciones del mes.'],
                ['Pegatinas', 'Pequeñas pegatinas para coleccionar.'],
                ['Regalos y sorpresas', 'Detalles que cambian en cada edición.'],
                ['Contenido digital', 'Vídeos y material complementario solo para suscriptores.'],
            ] as $order => [$title, $description]) {
                MailClubItem::query()->create(['title' => $title, 'description' => $description, 'sort_order' => $order]);
            }
        }

        if (MailClubFaq::query()->doesntExist()) {
            foreach ([
                ['¿Cuándo se cobra la suscripción?', 'La fecha de cobro está por definir. Se mostrará aquí en cuanto se confirme.'],
                ['¿Puedo cancelar?', 'Sí. Puedes gestionar o cancelar tu suscripción desde el portal de facturación de tu cuenta.'],
                ['¿Cuándo llega el envío?', 'Los plazos de envío están por definir y se indicarán en cada edición.'],
                ['¿Puedo cambiar mi dirección?', 'Sí, desde tu cuenta. Las ediciones ya preparadas conservan la dirección con la que se prepararon.'],
            ] as $order => [$question, $answer]) {
                MailClubFaq::query()->create(['question' => $question, 'answer' => $answer, 'sort_order' => $order]);
            }
        }
    }
}
