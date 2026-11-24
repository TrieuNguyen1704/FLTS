<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\LearningObject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class ExportLearningObjectsCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_prints_the_latest_version_of_each_learning_object(): void
    {
        $owner = User::create(['name' => 'Owner', 'email' => 'export@flts.test', 'password' => bcrypt('Password123'), 'role' => 'lecturer']);
        $course = Course::create(['name' => 'Export', 'code' => 'EXP', 'lecturer_id' => $owner->id]);
        $quiz = LearningObject::create([
            'course_id' => $course->id, 'class_section_id' => $course->primarySection()->id, 'type' => 'quiz',
            'title' => 'Quiz', 'status' => 'draft', 'created_by' => $owner->id,
        ]);
        foreach ([1, 2] as $number) {
            $quiz->versions()->create([
                'version_number' => $number, 'title' => "Quiz v{$number}", 'change_type' => 'generated', 'created_by' => $owner->id,
                'content_payload' => ['questions' => [['question_text' => "Câu bản {$number}", 'options' => []]]],
                'generation_params' => ['topic' => 'Vật chất và ý thức', 'scope_mode' => 'topic'],
            ]);
        }

        $this->assertSame(0, Artisan::call('evaluation:export-learning-objects', ['ids' => [$quiz->id]]));
        $export = json_decode(Artisan::output(), true);
        $this->assertSame('Quiz v2', $export[0]['title']);
        $this->assertSame('Câu bản 2', $export[0]['payload']['questions'][0]['question_text']);
        $this->assertSame('Vật chất và ý thức', $export[0]['topic']);

        $this->assertSame(1, Artisan::call('evaluation:export-learning-objects', ['ids' => [$quiz->id, 999]]));
    }
}
