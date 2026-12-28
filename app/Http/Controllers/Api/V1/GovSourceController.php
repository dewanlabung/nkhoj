<?php

namespace App\Http\Controllers\Api\V1;

use App\Domains\GovInfo\Models\InformationSource;

/** The official sources the site follows, for the Android and iOS apps. */
class GovSourceController extends ContentController
{
    public function index()
    {
        return $this->one(InformationSource::where('enabled', true)->orderBy('priority')->orderBy('name_en')->get()
            ->map(fn (InformationSource $s) => [
                'key' => $s->key, 'name_ko' => $s->name_ko, 'name_en' => $s->name_en,
                'category' => $s->category, 'website' => $s->source_url,
            ])->all());
    }
}
