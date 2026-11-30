<?php

namespace App\Services;

use App\Models\LicencaSemVencimento;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class LicencaSemVencimentoPdfService
{
    public function gerar(LicencaSemVencimento $licenca): string
    {
        $path = 'LicencasSemVencimento/licenca-' . $licenca->id . '-' . Str::uuid() . '.pdf';

        try {
            $pdf = Pdf::loadView('licencas-sem-vencimento.pdf', compact('licenca'))
                ->setPaper('a4', 'portrait');
            if (!Storage::disk('local')->put($path, $pdf->output())) {
                throw new RuntimeException('Não foi possível salvar o PDF da licença.');
            }
        } catch (Throwable $e) {
            Storage::disk('local')->delete($path);
            throw $e;
        }

        return $path;
    }
}
