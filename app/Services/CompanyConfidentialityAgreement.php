<?php

namespace App\Services;

use App\Models\Company;
use App\Models\CompanySettings;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;
use Mpdf\Mpdf;

class CompanyConfidentialityAgreement
{
    public function pdf(Company $company, ?string $projectName = null): string
    {
        $issuer = CompanySettings::first();
        if (! $issuer || blank($issuer->name)) {
            throw ValidationException::withMessages(['agreement' => 'Uzupełnij nazwę swojej firmy w ustawieniach danych firmy.']);
        }
        $temp = storage_path('framework/cache/company-agreements');
        File::ensureDirectoryExists($temp);
        $pdf = new Mpdf(['mode' => 'utf-8', 'format' => 'A4', 'default_font' => 'dejavusans', 'default_font_size' => 10,
            'margin_left' => 16, 'margin_right' => 16, 'margin_top' => 14, 'margin_bottom' => 17, 'tempDir' => $temp]);
        $pdf->SetTitle('Umowa o zachowaniu poufności - '.$company->name);
        $pdf->SetAuthor($issuer->name);
        $pdf->SetHTMLFooter('<div style="font-size:8pt;text-align:right;color:#777">Umowa poufności · do podpisu · {PAGENO}/{nbpg}</div>');
        $pdf->WriteHTML(view('companies.contracts.nda-pdf', compact('issuer', 'company', 'projectName'))->render());

        return $pdf->Output('', 'S');
    }
}
