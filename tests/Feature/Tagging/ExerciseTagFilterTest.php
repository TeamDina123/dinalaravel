<?php

namespace Tests\Feature\Tagging;

use App\Http\Controllers\Api\ExerciseController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ExerciseTagFilterTest extends TestCase
{
    public function createApplication()
    {
        $app = require __DIR__.'/../../../bootstrap/app.php';
        $app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'regression', 'database.connections.regression' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '',
        ]]);

        Schema::create('exercises', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('type')->nullable();
            $table->text('tags')->nullable();
            $table->string('language')->nullable();
            $table->json('locale_translations')->nullable();
            $table->string('image')->nullable();
            $table->string('video_url')->nullable();
            $table->string('video_type')->nullable();
            $table->string('custom_thumbnail')->nullable();
            $table->timestamps();
        });
        Schema::create('tags', function (Blueprint $table) {
            $table->id();
            $table->string('name');
        });

        DB::table('tags')->insert([
            ['id' => 8, 'name' => 'Chest (inner)'],
            ['id' => 18, 'name' => 'Shoulder (front)'],
            ['id' => 738, 'name' => 'Knee friendly'],
        ]);

        DB::table('exercises')->insert([
            [
                'id' => 1,
                'title' => 'Incline Press',
                'type' => 'strength',
                'tags' => '[8,18]',
                'language' => 'en',
                'created_at' => now()->subMinute(),
                'updated_at' => now()->subMinute(),
            ],
            [
                'id' => 2,
                'title' => 'Hanging Leg raises Bent Knee',
                'type' => 'strength',
                'tags' => '[18,738]',
                'language' => 'en',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
    }

    public function test_chest_tag_filter_excludes_exercises_whose_ids_only_contain_the_same_digits(): void
    {
        $response = (new ExerciseController())->getExercisesForUsers(
            Request::create('/api/get-all-exercises', 'GET', ['tags' => '8'])
        )->getData(true);

        $ids = array_column($response['data'], 'id');
        $this->assertSame([1], $ids, 'Tag 8 must not match exercises tagged 18 or 738.');
        $this->assertSame(['Chest (inner)', 'Shoulder (front)'], $response['data'][0]['tagNames']);
    }
}
