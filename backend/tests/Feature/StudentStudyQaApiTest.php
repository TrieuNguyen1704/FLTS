<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\SystemSetting;
use App\Models\TeachingDocument;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class StudentStudyQaApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_enrolled_student_gets_grounded_answer_and_logs_event(): void
    {
        [$lecturer] = $this->userWithToken('lecturer', 'lec');
        [$student, $studentToken] = $this->userWithToken('student', 'stu');
        $course = Course::create(['lecturer_id' => $lecturer->id, 'name' => 'DSA', 'code' => 'DSA-101']);
        $course->students()->attach($student->id);
        $doc = TeachingDocument::create([
            'course_id' => $course->id,
            'uploaded_by' => $lecturer->id,
            'original_name' => 'giaotrinh-dsa.pdf',
            'stored_path' => 'documents/giaotrinh-dsa.pdf',
            'mime_type' => 'application/pdf',
            'extension' => 'pdf',
            'size_bytes' => 2048,
            'processing_status' => 'processed',
        ]);

        Http::fake([
            '*/internal/v1/tutor/ask' => Http::response([
                'supported' => true,
                'answer' => 'QuickSort dùng chiến lược chia để trị với độ phức tạp trung bình $O(n \log n)$.',
                'refusal_reason' => null,
                'citations' => [
                    [
                        'vector_id' => 'vec-1',
                        'document_id' => $doc->id,
                        'document_name' => null,
                        'source_locator' => 'Trang 12',
                        'heading_path' => ['Chương 2', 'QuickSort'],
                        'excerpt' => 'QuickSort chia mảng theo phần tử chốt (pivot)...',
                    ],
                ],
                'follow_up_questions' => ['Khi nào QuickSort đạt $O(n^2)$?'],
            ], 200),
        ]);

        $response = $this->withToken($studentToken)->postJson("/api/courses/{$course->id}/study-qa", [
            'question' => 'Cho ví dụ thêm?',
            'context_hint' => 'Slide: QuickSort',
            'history' => [
                ['role' => 'user', 'content' => 'Độ phức tạp của QuickSort là bao nhiêu?'],
            ],
        ]);

        $response->assertOk()
            ->assertJsonPath('supported', true)
            ->assertJsonPath('citations.0.vector_id', 'vec-1')
            ->assertJsonPath('citations.0.document_name', 'giaotrinh-dsa.pdf');

        Http::assertSent(fn ($request) => $request['context_hint'] === 'Slide: QuickSort'
            && count($request['history'] ?? []) === 1);

        $this->assertDatabaseHas('learning_events', [
            'user_id' => $student->id,
            'course_id' => $course->id,
            'event_type' => 'study_qa_asked',
        ]);
    }

    public function test_unenrolled_student_is_forbidden_and_missing_docs_returns_422(): void
    {
        [$lecturer] = $this->userWithToken('lecturer', 'lec2');
        [$enrolled, $enrolledToken] = $this->userWithToken('student', 'stu-in');
        [, $outsiderToken] = $this->userWithToken('student', 'stu-out');

        $course = Course::create(['lecturer_id' => $lecturer->id, 'name' => 'DB', 'code' => 'DB-101']);
        $course->students()->attach($enrolled->id);

        $this->withToken($outsiderToken)->postJson("/api/courses/{$course->id}/study-qa", [
            'question' => 'Chuẩn hóa 3NF là gì?',
        ])->assertForbidden();

        $this->withToken($enrolledToken)->postJson("/api/courses/{$course->id}/study-qa", [
            'question' => 'Chuẩn hóa 3NF là gì?',
        ])->assertStatus(422);
    }

    public function test_kill_switch_blocks_study_qa_and_off_topic_returns_refusal(): void
    {
        Http::fake([
            '*/internal/v1/tutor/ask' => Http::response([
                'supported' => false,
                'answer' => '',
                'refusal_reason' => 'Câu hỏi nằm ngoài phạm vi giáo trình.',
                'citations' => [],
                'follow_up_questions' => [],
            ], 200),
        ]);

        [$lecturer] = $this->userWithToken('lecturer', 'lec3');
        [$student, $studentToken] = $this->userWithToken('student', 'stu3');
        $course = Course::create(['lecturer_id' => $lecturer->id, 'name' => 'OS', 'code' => 'OS-101']);
        $course->students()->attach($student->id);
        TeachingDocument::create([
            'course_id' => $course->id,
            'uploaded_by' => $lecturer->id,
            'original_name' => 'os.pdf',
            'stored_path' => 'documents/os.pdf',
            'mime_type' => 'application/pdf',
            'extension' => 'pdf',
            'size_bytes' => 1024,
            'processing_status' => 'processed',
        ]);

        SystemSetting::create(['key' => 'ai_generation_enabled', 'value' => '0']);
        $this->withToken($studentToken)->postJson("/api/courses/{$course->id}/study-qa", [
            'question' => 'Deadlock là gì?',
        ])->assertStatus(429);

        SystemSetting::where('key', 'ai_generation_enabled')->update(['value' => '1']);
        SystemSetting::updateOrCreate(['key' => 'ai_daily_qa_limit_per_student'], ['value' => '1']);

        $this->withToken($studentToken)->postJson("/api/courses/{$course->id}/study-qa", [
            'question' => 'Cách nấu bún bò?',
        ])->assertOk()
            ->assertJsonPath('supported', false)
            ->assertJsonPath('refusal_reason', 'Câu hỏi nằm ngoài phạm vi giáo trình.')
            ->assertJsonPath('quota.used', 1)
            ->assertJsonPath('quota.limit', 1)
            ->assertJsonPath('quota.remaining', 0);

        $this->withToken($studentToken)->getJson('/api/me/ai-quota')
            ->assertOk()
            ->assertJsonPath('study_qa.used', 1)
            ->assertJsonPath('study_qa.remaining', 0);

        $this->withToken($studentToken)->postJson("/api/courses/{$course->id}/study-qa", [
            'question' => 'Câu hỏi thứ hai trong ngày?',
        ])->assertStatus(429);
    }

    private function userWithToken(string $role, string $prefix): array
    {
        $user = User::create([
            'name' => ucfirst($prefix),
            'email' => $prefix.'@flts.test',
            'password' => Hash::make('Password123!'),
            'role' => $role,
        ]);
        $token = $prefix.'-token';
        $user->update(['api_token_hash' => hash('sha256', $token)]);

        return [$user, $token];
    }
}
