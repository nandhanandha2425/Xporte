<?php

namespace App\Domain\Quotations;

use App\Models\QuotationOffer;
use App\Settings\GeneralSettings;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

final class OfferPdf
{
    public function __construct(private readonly GeneralSettings $brand) {}

    public function render(QuotationOffer $offer, ?string $verificationUrl = null): string
    {
        $directory = sys_get_temp_dir().'/quotation-'.Str::uuid();
        File::makeDirectory($directory, 0700);

        try {
            $options = new Options([
                'chroot' => [resource_path('fonts')],
                'tempDir' => $directory,
                'fontDir' => $directory,
                'fontCache' => $directory,
                'isRemoteEnabled' => false,
                'isPhpEnabled' => false,
                'isJavascriptEnabled' => false,
                'isFontSubsettingEnabled' => true,
            ]);
            $options->setAllowedProtocols(['file://', 'data://']);
            $renderer = new Dompdf($options);
            $renderer->setPaper('A4');
            $renderer->loadHtml(view('pdf.quotation', [
                'offer' => $offer,
                'lines' => $offer->lines()->orderBy('sort_order')->get(),
                'charges' => $offer->charges()->orderBy('sort_order')->get(),
                'brand' => $this->brand,
                'logoDataUri' => $this->logoDataUri(),
                'font' => resource_path('fonts/NotoSans-Regular.ttf'),
                'verificationUrl' => $verificationUrl,
            ])->render(), 'UTF-8');
            $renderer->render();
            $renderer->getCanvas()->page_text(486, 814, 'Page {PAGE_NUM} of {PAGE_COUNT}', 'Helvetica', 8, [0.25, 0.31, 0.39]);

            return $renderer->output();
        } finally {
            File::deleteDirectory($directory);
        }
    }

    private function logoDataUri(): ?string
    {
        $path = public_path('images/brand/xporte-logo.png');
        if (! is_file($path)) {
            return null;
        }

        $contents = file_get_contents($path);

        return is_string($contents) ? 'data:image/png;base64,'.base64_encode($contents) : null;
    }
}
