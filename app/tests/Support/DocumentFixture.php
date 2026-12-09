<?php

namespace Tests\Support;

use RuntimeException;
use ZipArchive;

final class DocumentFixture
{
    /** @param list<string> $pages */
    public static function pdf(string $path, array $pages): void
    {
        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Count '.count($pages).' /Kids ['
                .implode(' ', array_map(fn ($index) => (4 + 2 * $index).' 0 R', array_keys($pages))).'] >>',
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        ];
        foreach ($pages as $index => $text) {
            $objects[] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << /Font << /F1 3 0 R >> >> /Contents '.(5 + 2 * $index).' 0 R >>';
            $text = addcslashes($text, '\\()');
            $stream = "BT /F1 30 Tf 72 680 Td ($text) Tj ET";
            $objects[] = '<< /Length '.strlen($stream)." >>\nstream\n".$stream."\nendstream";
        }

        self::writePdf($path, $objects);
    }

    public static function scannedPdf(string $path, string $jpeg, string $privateMarker): void
    {
        $size = getimagesizefromstring($jpeg);
        if ($size === false) {
            throw new RuntimeException('Invalid scanned image fixture.');
        }
        $page = 'q 540 0 0 270 36 256 cm /I1 Do Q';
        self::writePdf($path, [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Count 2 /Kids [3 0 R 5 0 R] >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R /Resources << >> >>',
            "<< /Length 0 >>\nstream\n\nendstream",
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 6 0 R /Resources << /XObject << /I1 7 0 R >> >> /Metadata 8 0 R >>',
            '<< /Length '.strlen($page)." >>\nstream\n".$page."\nendstream",
            '<< /Type /XObject /Subtype /Image /Width '.$size[0].' /Height '.$size[1]
                .' /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length '.strlen($jpeg)." >>\nstream\n".$jpeg."\nendstream",
            '<< /Type /Metadata /Subtype /XML /Length '.strlen($privateMarker)." >>\nstream\n".$privateMarker."\nendstream",
        ]);
    }

    /** @param list<string> $objects */
    private static function writePdf(string $path, array $objects): void
    {
        $output = "%PDF-1.4\n";
        $offsets = "0000000000 65535 f \n";
        foreach ($objects as $index => $content) {
            $offsets .= sprintf("%010d 00000 n \n", strlen($output));
            $output .= ($index + 1)." 0 obj\n".$content."\nendobj\n";
        }
        $xref = strlen($output);
        file_put_contents($path, $output."xref\n0 ".(count($objects) + 1)."\n".$offsets
            ."trailer\n<< /Size ".(count($objects) + 1)." /Root 1 0 R >>\nstartxref\n".$xref."\n%%EOF\n");
    }

    /** @param list<string> $pages @param array<string, string> $extras */
    public static function word(string $path, array $pages, array $extras = []): void
    {
        $paragraphs = [];
        foreach ($pages as $index => $page) {
            if ($index > 0) {
                $paragraphs[] = '<w:p><w:r><w:br w:type="page"/></w:r></w:p>';
            }
            $paragraphs[] = '<w:p><w:r><w:t>'.htmlspecialchars($page, ENT_XML1).'</w:t></w:r></w:p>';
        }

        self::zip($path, [
            '[Content_Types].xml' => '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
                .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
                .'<Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/></Types>',
            '_rels/.rels' => '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/></Relationships>',
            'word/document.xml' => '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>'
                .implode('', $paragraphs).'</w:body></w:document>',
            ...$extras,
        ]);
    }

    public static function workbook(string $path): void
    {
        self::zip($path, [
            '[Content_Types].xml' => '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
                .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
                .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
                .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>',
            '_rels/.rels' => '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
            'xl/workbook.xml' => '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Products" sheetId="1" r:id="rId1"/></sheets></workbook>',
            'xl/_rels/workbook.xml.rels' => '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>',
            'xl/worksheets/sheet1.xml' => '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'
                .'<row r="1"><c r="A1" t="inlineStr"><is><t>Product specification sheet</t></is></c></row></sheetData></worksheet>',
        ]);
    }

    /** @param array<string, string> $entries */
    private static function zip(string $path, array $entries): void
    {
        $archive = new ZipArchive;
        if ($archive->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Could not create Office fixture.');
        }
        foreach ($entries as $name => $content) {
            $archive->addFromString($name, $content);
        }
        $archive->close();
    }
}
