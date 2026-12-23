<?php

use App\Models\User;
use Illuminate\Support\Facades\File;

/*
 * The owner is told on the day page about days without a backup.
 */

beforeEach(function () {
    $this->folder = storage_path('framework/testing/backup-notice');
    File::deleteDirectory($this->folder);
    config(['daftar.backup.path' => $this->folder]);
    $this->travelTo('2026-12-23 10:00');
    $this->owner = User::factory()->owner()->create();
});

afterEach(fn () => File::deleteDirectory($this->folder));

function backupsOn(string ...$days): void
{
    File::ensureDirectoryExists(test()->folder);

    foreach ($days as $day) {
        File::put(test()->folder."/nuqta-shahn-2026-{$day}.sql.gz", 'copy');
    }
}

test('nothing is said while every day has a copy, or today\'s is still to come', function () {
    backupsOn('12-20', '12-21', '12-22');

    $this->actingAs($this->owner)->get('/')->assertOk()->assertDontSee('نسخة احتياطية')->assertDontSee('data-backup-notice', false);
});

test('a missed day is named, with the later copy that covers it', function () {
    backupsOn('12-15', '12-16', '12-18', '12-19', '12-21', '12-22', '12-23');

    $this->actingAs($this->owner)->get('/')
        ->assertSee('لم تُحفظ نسخة احتياطية يوم الخميس 17-12، ويوم الأحد 20-12.')
        ->assertSee('حُفظت بعدها نسخة كاملة يوم الأربعاء 23-12')
        ->assertSee('data-backup-notice="2026-12-20"', false);
});

test('an old missed day is no longer mentioned', function () {
    backupsOn('12-10', '12-16', '12-17', '12-18', '12-19', '12-20', '12-21', '12-22');

    $this->actingAs($this->owner)->get('/')->assertDontSee('data-backup-notice', false);
});

test('it warns while the latest work has no copy', function () {
    backupsOn('12-19', '12-20');

    $this->actingAs($this->owner)->get('/')->assertSee('لم تُحفظ نسخة احتياطية منذ يوم الأحد 20-12');
});

test('it warns when the folder is missing or empty', function () {
    $this->actingAs($this->owner)->get('/')->assertSee('مجلد النسخ الاحتياطي غير متاح');

    backupsOn();
    $this->get('/')->assertSee('لم تُحفظ أي نسخة احتياطية بعد');
});

test('only the owner sees it, only on today, and only where backups are set up', function () {
    $this->actingAs(User::factory()->create())->get('/')->assertDontSee('النسخ الاحتياطي');
    $this->actingAs($this->owner)->get('/day/2026-12-22')->assertOk()->assertDontSee('النسخ الاحتياطي');

    config(['daftar.backup.path' => null]);
    $this->get('/')->assertOk()->assertDontSee('النسخ الاحتياطي');
});
