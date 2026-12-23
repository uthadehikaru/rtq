<?php

use App\Models\Batch;
use App\Models\Course;
use App\Models\Present;
use App\Models\Salary;
use App\Models\SalaryDetail;
use App\Models\Schedule;
use App\Models\Setting;
use App\Models\User;
use App\Services\SalaryService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function salaryScheduleWith($courseType, $members, $operan)
{
    $settings = [
        'tahsin_anak' => 50000,
        'tahsin_dewasa' => 50000,
        'tahsin_balita' => 50000,
        'oper_santri_tahsin_anak' => 10000,
        'oper_santri_tahsin_dewasa' => 12000,
        'oper_santri_tahsin_balita' => 10000,
        'oper_santri' => 0,
        'transportasi' => 0,
        'tunjangan' => 0,
        'telat_tanpa_konfirmasi' => 0,
        'maks_telat_dengan_konfirmasi' => 0,
        'maks_izin' => 0,
        'maks_waktu_telat' => 10,
    ];
    foreach ($settings as $name => $payload) {
        Setting::updateOrCreate(['group' => 'salary', 'name' => $name], ['payload' => $payload]);
    }

    $teacher = createUser('teacher');
    $course = Course::factory()->create(['type' => $courseType]);
    $batch = Batch::factory()->create(['course_id' => $course->id]);
    $schedule = Schedule::create([
        'batch_id' => $batch->id,
        'scheduled_at' => '2026-12-01',
        'start_at' => '2026-12-01 08:00:00',
        'place' => 'RTQ',
    ]);

    Present::create([
        'schedule_id' => $schedule->id,
        'user_id' => $teacher->id,
        'type' => 'teacher',
        'status' => 'present',
        'attended_at' => '2026-12-01 08:00:00',
    ]);
    foreach (User::factory()->count($members + $operan)->create() as $index => $user) {
        Present::create([
            'schedule_id' => $schedule->id,
            'user_id' => $user->id,
            'type' => 'member',
            'status' => 'present',
            'is_transfer' => $index >= $members,
        ]);
    }

    return $schedule;
}

test('operan is paid separately and does not change the class size', function ($type, $members, $operan, $size, $base, $nominalOper) {
    $schedule = salaryScheduleWith($type, $members, $operan);
    $salary = Salary::create([
        'name' => 'Desember',
        'start_date' => '2026-12-01',
        'end_date' => '2026-12-31',
    ]);

    (new SalaryService)->calculate($salary->id);

    $detail = SalaryDetail::where('salary_id', $salary->id)->firstOrFail();
    expect($schedule->size_type)->toBe($size)
        ->and($schedule->load('presents')->size_type)->toBe($size)
        ->and($detail->summary['base'])->toEqual($base)
        ->and($detail->summary['oper_santri'])->toBe($operan)
        ->and($detail->summary['nominal_oper'])->toEqual($nominalOper)
        ->and($detail->amount)->toEqual($base + $nominalOper);
})->with([
    'dewasa kecil stays kecil' => ['Tahsin Dewasa', 9, 3, 'kecil', 50000, 36000],
    'dewasa besar gets no extra fee' => ['Tahsin Dewasa', 15, 1, 'besar', 100000, 12000],
    'anak kecil stays kecil' => ['Tahsin Anak', 10, 2, 'kecil', 50000, 20000],
    'without operan' => ['Tahsin Dewasa', 12, 0, 'sedang', 75000, 0],
]);
