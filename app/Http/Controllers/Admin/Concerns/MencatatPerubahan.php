<?php

namespace App\Http\Controllers\Admin\Concerns;

use App\Models\ActivityLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

/**
 * Menyimpan perubahan model sekaligus mencatat nilai lama dan barunya ke riwayat aktivitas.
 */
trait MencatatPerubahan
{
    protected function ubahDanCatat(Model $model, array $data, string $keterangan): void
    {
        $model->fill($data);
        $baru = $model->getDirty();
        $lama = Arr::only($model->getOriginal(), array_keys($baru));
        $model->save();

        ActivityLog::catat('ubah', $model, $keterangan, $lama ?: null, $baru ?: null);
    }
}
