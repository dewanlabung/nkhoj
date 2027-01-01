<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The owner's work and student routes: the visa types they name and one rule per step.
 * Rules stay hidden from the path finder until an admin gives them a checked date.
 */
return new class extends Migration
{
    private const STATUS_TABLE = 'https://www.law.go.kr/LSW/flDownload.do?gubun=&flSeq=152014589&bylClsCd=110201';
    private const F5_TABLE = 'https://www.law.go.kr/flDownload.do?gubun=&flSeq=85170247';

    public function up(): void
    {
        $docs = fn (string ...$extra) => implode("\n", [
            'तलको सूची सामान्य हो। आफ्नो भिसाको पूरा सूची HiKorea वा 1345 बाट पक्का गर्नुहोस्',
            'राहदानी (여권)', 'विदेशी दर्ता कार्ड (외국인등록증)', 'एकीकृत आवेदन फारम (통합신청서)', 'फोटो र दस्तुर', 'बसोबासको ठेगाना खुल्ने प्रमाण', ...$extra,
        ]);
        $types = [
            ['E-7-4R', '지역특화 숙련기능인력', 'क्षेत्रीय दक्ष कामदार', 'work', 25, 'जनसंख्या घट्दो क्षेत्रमा काम गर्ने दक्ष कामदारका लागि E-7-4 को क्षेत्रीय प्रकार।',
                "स्थानीय सरकारको सिफारिस चाहिन्छ\nE-7-4 का अंक, आम्दानी र भाषा शर्त पनि हेरिन्छ\nतोकिएको क्षेत्रमा बसोबास र रोजगार गर्नुपर्छ",
                $docs('रोजगार करारपत्र', 'स्थानीय सरकारको सिफारिसपत्र', 'आम्दानी र कोरियन भाषाको प्रमाण'), 'क्षेत्रको शर्त पूरा गर्दै F-2-R तिर जाने बाटो खोजिन्छ। शर्त जाँच्नुहोस्', null],
        ];
        foreach ($types as [$code, $ko, $ne, $group, $sort, $summary, $requirements, $documents, $changes, $source]) {
            DB::table('visa_types')->insertOrIgnore([
                'code' => $code, 'name_ko' => $ko, 'name_ne' => $ne, 'group' => $group, 'sort' => $sort, 'summary' => $summary,
                'requirements' => $requirements, 'documents' => $documents, 'changes' => $changes, 'source_url' => $source,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $region = "स्थानीय सरकारको सिफारिस\nजनसंख्या घट्दो क्षेत्रमा बसोबास र रोजगार";
        $rules = [
            ['E-9', 'E-7-4R', 24, "years_korea >= 2 | कोरियामा २ वर्ष वा बढी बसेको\n{$region}\nअंक, आम्दानी र भाषा शर्त", null],
            ['E-7-4', 'F-2-R', 24, $region, null],
            ['E-7-4R', 'F-2-R', 24, $region, null],
            ['D-2', 'F-2-R', 24, "degree >= 1 | डिग्री पूरा\n{$region}\nआम्दानी र कोरियन भाषा शर्त", null],
            ['F-2-R', 'F-5', 60, "D-7 देखि E-7 वा F-2 मा जम्मा ५ वर्ष (E-7-4 को समय गनिन्छ, E-9 र D-2 को गनिँदैन)\nचाल-चलन र जीविका चलाउने क्षमताको शर्त\nkiip >= 5 | KIIP तह ५ वा समकक्ष", self::F5_TABLE],
        ];
        foreach ($rules as [$from, $to, $months, $conditions, $source]) {
            DB::table('visa_rules')->insertOrIgnore(['from_code' => $from, 'to_code' => $to, 'min_months' => $months, 'conditions' => $conditions,
                'source_url' => $source, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
    }
};
