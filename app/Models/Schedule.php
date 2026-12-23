<?php

namespace App\Models;

use App\Services\BatchService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class Schedule extends Model
{
    use HasFactory;

    protected $fillable = [
        'scheduled_at',
        'batch_id',
        'start_at',
        'end_at',
        'place',
    ];

    protected $casts = [
        'scheduled_at' => 'datetime',
        'start_at' => 'datetime',
        'end_at' => 'datetime',
    ];

    public function batch()
    {
        return $this->belongsTo(Batch::class);
    }

    public function presents()
    {
        return $this->hasMany(Present::class);
    }

    public function teachers(): Collection
    {
        $teachers = $this->presents->filter(function ($present, $key) {
            return $present->type == 'teacher';
        });

        $users = $teachers->pluck('user_id');

        return User::whereIn('id', $users)->get();
    }

    public function getSizeTypeAttribute()
    {
        return $this->getSizeType($this->classMemberCount());
    }

    /**
     * Members that determine the class size. Operan (transferred) members are
     * paid separately, so they never change the size of the class.
     */
    public function classMemberCount(): int
    {
        return $this->memberPresents()->where('is_transfer', false)->count();
    }

    public function operanCount(): int
    {
        return $this->memberPresents()->where('is_transfer', true)->count();
    }

    public function getMembersLabelAttribute(): string
    {
        $operan = $this->operanCount();

        return $this->classMemberCount().($operan > 0 ? ' + '.$operan.' operan' : '');
    }

    /**
     * Uses the presents already loaded, if any, to avoid a query per row in lists.
     */
    private function memberPresents()
    {
        return $this->relationLoaded('presents')
            ? $this->presents->where('type', 'member')
            : $this->presents()->member();
    }

    public function getSizeType($count)
    {
        return (new BatchService)->getSizeType($this->batch->course->type, $count);
    }
}
