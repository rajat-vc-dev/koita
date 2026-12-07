<?php

namespace App\Support;

use App\Models\PeopleChoiceVoter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
use ZipArchive;

class AudienceChoiceResultsExport
{
    public static function download(): StreamedResponse
    {
        $voters = PeopleChoiceVoter::query()
            ->whereNotNull('ballot_submitted_at')
            ->latest('ballot_submitted_at')
            ->latest('id')
            ->get(['id', 'name', 'email', 'marketing_consented_at']);

        $choices = DB::table('people_choice_votes')
            ->whereIn('voter_id', $voters->modelKeys())
            ->orderBy('rank')
            ->get(['voter_id', 'rank', 'profile_title'])
            ->groupBy('voter_id');

        $rows = $voters->map(function (PeopleChoiceVoter $voter) use ($choices): array {
            $ranked = $choices->get($voter->id, collect())
                ->map(fn (object $choice): string => $choice->rank.' '.$choice->profile_title)
                ->implode("\n");

            return [
                'name' => $voter->name,
                'email' => $voter->email,
                'marketing' => $voter->marketing_consented_at ? 'Checked' : 'Unchecked',
                'choices' => $ranked,
                'votes' => $choices->get($voter->id, collect())->count(),
            ];
        })->all();

        $voteCount = array_sum(array_column($rows, 'votes'));
        $voterCount = $voters->pluck('email')->unique()->count();
        $summary = number_format($voterCount).' Unique '.Str::plural('Voter', $voterCount)
            .' | Total '.number_format($voteCount).' '.Str::plural('Vote', $voteCount);

        $filename = 'audience-choice-awards-results-'.now()->format('Y-m-d-His').'.xlsx';

        return response()->streamDownload(function () use ($summary, $rows): void {
            $path = tempnam(sys_get_temp_dir(), 'aca');
            self::write($path, $summary, $rows);
            readfile($path);
            unlink($path);
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * @param  list<array{name: string, email: string, marketing: string, choices: string, votes: int}>  $rows
     */
    public static function write(string $path, string $summary, array $rows): void
    {
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', self::contentTypes());
        $zip->addFromString('_rels/.rels', self::rootRels());
        $zip->addFromString('xl/workbook.xml', self::workbook());
        $zip->addFromString('xl/_rels/workbook.xml.rels', self::workbookRels());
        $zip->addFromString('xl/styles.xml', self::styles());
        $zip->addFromString('xl/worksheets/sheet1.xml', self::sheet($summary, $rows));
        $zip->close();
    }

    /**
     * @param  list<array{name: string, email: string, marketing: string, choices: string, votes: int}>  $rows
     */
    private static function sheet(string $summary, array $rows): string
    {
        $lastRow = max(4, 4 + count($rows));
        $xml = [];
        $xml[] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
        $xml[] = '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">';
        $xml[] = '<dimension ref="A1:E'.$lastRow.'"/>';
        $xml[] = '<sheetViews><sheetView tabSelected="1" workbookViewId="0"><pane ySplit="4" topLeftCell="A5" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>';
        $xml[] = '<sheetFormatPr defaultRowHeight="15"/>';
        $xml[] = '<cols>';
        $xml[] = '<col min="1" max="1" width="28" customWidth="1"/>';
        $xml[] = '<col min="2" max="2" width="36" customWidth="1"/>';
        $xml[] = '<col min="3" max="3" width="22" customWidth="1"/>';
        $xml[] = '<col min="4" max="4" width="48" customWidth="1"/>';
        $xml[] = '<col min="5" max="5" width="14" customWidth="1"/>';
        $xml[] = '</cols>';
        $xml[] = '<sheetData>';
        $xml[] = '<row r="1" ht="22" customHeight="1">'.self::text('A1', 'Audience Choice Awards results', 1).'</row>';
        $xml[] = '<row r="2" ht="18" customHeight="1">'.self::text('A2', $summary, 2).'</row>';
        $xml[] = '<row r="3"/>';
        $xml[] = '<row r="4" ht="18" customHeight="1">'
            .self::text('A4', 'Voter name', 3)
            .self::text('B4', 'Email', 3)
            .self::text('C4', 'Marketing checkbox', 3)
            .self::text('D4', 'Ranked choices', 3)
            .self::text('E4', 'No. of votes', 3)
            .'</row>';

        foreach ($rows as $index => $row) {
            $line = 5 + $index;
            $lines = max(1, substr_count($row['choices'], "\n") + ($row['choices'] === '' ? 0 : 1));
            $height = max(18, $lines * 16);
            $marketingStyle = $row['marketing'] === 'Checked' ? 5 : 6;
            $xml[] = '<row r="'.$line.'" ht="'.$height.'" customHeight="1">'
                .self::text('A'.$line, $row['name'], 4)
                .self::text('B'.$line, $row['email'], 4)
                .self::text('C'.$line, $row['marketing'], $marketingStyle)
                .self::text('D'.$line, $row['choices'], 4)
                .'<c r="E'.$line.'" s="7"><v>'.(int) $row['votes'].'</v></c>'
                .'</row>';
        }

        $xml[] = '</sheetData>';
        $xml[] = '<autoFilter ref="A4:E'.$lastRow.'"/>';
        $xml[] = '<mergeCells count="2"><mergeCell ref="A1:E1"/><mergeCell ref="A2:E2"/></mergeCells>';
        $xml[] = '</worksheet>';

        return implode('', $xml);
    }

    private static function text(string $cell, string $value, int $style): string
    {
        $escaped = htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $escaped = str_replace(["\r\n", "\r", "\n"], '&#10;', $escaped);

        return '<c r="'.$cell.'" t="inlineStr" s="'.$style.'"><is><t xml:space="preserve">'.$escaped.'</t></is></c>';
    }

    private static function contentTypes(): string
    {
        return <<<'XML'
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">
<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>
<Default Extension="xml" ContentType="application/xml"/>
<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>
<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>
<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>
</Types>
XML;
    }

    private static function rootRels(): string
    {
        return <<<'XML'
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>
</Relationships>
XML;
    }

    private static function workbook(): string
    {
        return <<<'XML'
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">
<sheets><sheet name="Audience Choice Awards" sheetId="1" r:id="rId1"/></sheets>
</workbook>
XML;
    }

    private static function workbookRels(): string
    {
        return <<<'XML'
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>
<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>
</Relationships>
XML;
    }

    private static function styles(): string
    {
        return <<<'XML'
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">
<fonts count="6">
<font><sz val="11"/><name val="Calibri"/></font>
<font><b/><sz val="16"/><name val="Calibri"/></font>
<font><sz val="11"/><color rgb="FF666666"/><name val="Calibri"/></font>
<font><b/><sz val="11"/><name val="Calibri"/></font>
<font><b/><sz val="11"/><color rgb="FF1F9D4A"/><name val="Calibri"/></font>
<font><sz val="11"/><color rgb="FF6B6580"/><name val="Calibri"/></font>
</fonts>
<fills count="3">
<fill><patternFill patternType="none"/></fill>
<fill><patternFill patternType="gray125"/></fill>
<fill><patternFill patternType="solid"><fgColor rgb="FFF8CBAD"/><bgColor indexed="64"/></patternFill></fill>
</fills>
<borders count="2">
<border><left/><right/><top/><bottom/><diagonal/></border>
<border>
<left style="thin"><color rgb="FFD9D9D9"/></left>
<right style="thin"><color rgb="FFD9D9D9"/></right>
<top style="thin"><color rgb="FFD9D9D9"/></top>
<bottom style="thin"><color rgb="FFD9D9D9"/></bottom>
<diagonal/>
</border>
</borders>
<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>
<cellXfs count="8">
<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>
<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>
<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1"/>
<xf numFmtId="0" fontId="3" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="center" wrapText="1"/></xf>
<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1"><alignment vertical="top" wrapText="1"/></xf>
<xf numFmtId="0" fontId="4" fillId="0" borderId="1" xfId="0" applyFont="1" applyBorder="1" applyAlignment="1"><alignment vertical="center"/></xf>
<xf numFmtId="0" fontId="5" fillId="0" borderId="1" xfId="0" applyFont="1" applyBorder="1" applyAlignment="1"><alignment vertical="center"/></xf>
<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>
</cellXfs>
</styleSheet>
XML;
    }
}
