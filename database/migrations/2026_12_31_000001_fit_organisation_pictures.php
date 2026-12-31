<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Iquesters\UserInterface\Support\FixedPicture;

/**
 * Logos and covers uploaded before in the shape every page shows (1:1 and 3:1): the whole picture, a
 * cover's sides filled with a blurred copy. Each is a new file beside the old one, which stays, so this
 * can be undone. One that is missing or can't be read stays as it is.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->pictures(function (object $meta) {
            $shape = $meta->meta_key === 'logo_path' ? [1.0, 800, false] : [3.0, 1800, true];

            return rescue(fn () => FixedPicture::refit($meta->meta_value, 'local', ...$shape));
        });
    }

    public function down(): void
    {
        $this->pictures(function (object $meta) {
            $original = FixedPicture::original($meta->meta_value);
            if (! $original || ! Storage::disk('local')->exists($original)) {
                return null;
            }
            Storage::disk('local')->delete($meta->meta_value);

            return $original;
        });
    }

    /** Each logo and cover, given the path $change answers (null: as it is). */
    private function pictures(Closure $change): void
    {
        DB::table('organisation_metas')->whereIn('meta_key', ['logo_path', 'cover_path'])->select('id', 'meta_key', 'meta_value')->orderBy('id')
            ->each(function (object $meta) use ($change) {
                $path = $meta->meta_value ? $change($meta) : null;
                if ($path) {
                    DB::table('organisation_metas')->where('id', $meta->id)->update(['meta_value' => $path]);
                }
            });
    }
};
