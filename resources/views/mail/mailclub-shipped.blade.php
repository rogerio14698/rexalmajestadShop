<!DOCTYPE html>
<html lang="es">
<body style="margin: 0; padding: 24px; background-color: #f4efe6; font-family: Arial, sans-serif; color: #1c1c24; line-height: 1.5;">
    <div style="max-width: 570px; margin: 0 auto;">
        <p style="color: #1f2a9e; font-size: 19px; font-weight: bold;">Rexalmajestad</p>
        <div style="padding: 24px; background-color: #fffdf9; border: 1px solid #d7ddf6;">
            <h1 style="color: #1f2a9e;">Tu carta ya ha salido</h1>
            <p>
                La edición{{ $edition ? ' de '.$edition : '' }} del Mail Club ya está en camino por correo ordinario.
            </p>
            @if ($carrier || $trackingNumber)
                <p>
                    @if ($carrier){{ $carrier }}@endif
                    @if ($trackingNumber) — seguimiento: <strong>{{ $trackingNumber }}</strong>@endif
                </p>
            @endif
            <p>Al enviarse por correo ordinario, el envío no está cubierto en caso de extravío.</p>
        </div>
    </div>
</body>
</html>
