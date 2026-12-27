<?php

namespace App\Traits;

use App\Services\ThumbnailGenerator;

/**
 * Auto-generates a template thumbnail (gradient + title + topic badge, no AI
 * involved) for a model created without one of its own. The host model
 * defines which column holds the thumbnail and where the topic name/color
 * come from.
 */
trait GetsAutoThumbnail
{
    protected static function bootGetsAutoThumbnail(): void
    {
        static::creating(function ($model) {
            $field = $model->autoThumbnailField();

            if (!empty($model->{$field}) || empty($model->title)) {
                return;
            }

            try {
                $model->{$field} = app(ThumbnailGenerator::class)->generate(
                    $model->title,
                    $model->autoThumbnailTopicName(),
                    $model->autoThumbnailAccentColor(),
                );
            } catch (\Throwable $e) {
                report($e);
            }
        });
    }
}
