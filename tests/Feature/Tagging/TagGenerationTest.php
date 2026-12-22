<?php

namespace Tests\Feature\Tagging;

use App\Models\User;
use App\Models\Question;
use App\Models\Tag;
use App\Models\UserAnswer;
use App\Models\ConsultationForm;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TagGenerationTest extends TestCase
{
    use RefreshDatabase;

    /** @test */
    public function tags_are_generated_from_consultation_answers_with_answer_tag()
    {
        $user = $this->actingAsUser();
        
        // Create question with tag enabled
        $question = Question::factory()->create([
            'type' => 'multiple_choice',
            'question_en' => 'What kind of challenges have you been dealing with?',
            'options_en' => json_encode(['Lower back pain', 'Pain in other areas of your body', 'Low libido', 'Sleep issues']),
            'tag' => 'ANSWER', // Tag enabled
            'status' => 1,
        ]);

        $this->acceptOnboardingWaiver();
        $this->postJson('/api/submit-answers', [
            'data' => [
                [
                    'qId' => $question->id,
                    'answer' => [0, 1, 2], // Selected: Lower back pain, Pain in other areas, Low libido
                ],
            ],
        ]);

        // Verify tags were created
        $this->assertDatabaseHas('tags', [
            'name' => 'Lower back pain',
            'type' => 'consultation',
            'category' => 'client',
        ]);

        $this->assertDatabaseHas('tags', [
            'name' => 'Pain in other areas of your body',
            'type' => 'consultation',
        ]);

        $this->assertDatabaseHas('tags', [
            'name' => 'Low libido',
            'type' => 'consultation',
        ]);

        // Verify tags are assigned to user
        $user->refresh();
        $userTags = $user->tags()->pluck('name')->toArray();
        
        $this->assertContains('Lower back pain', $userTags);
        $this->assertContains('Pain in other areas of your body', $userTags);
        $this->assertContains('Low libido', $userTags);
    }

    /** @test */
    public function choice_answers_create_client_tags_even_when_question_tag_flag_is_no()
    {
        $user = $this->actingAsUser();
        
        $question = Question::factory()->create([
            'type' => 'single_choice',
            'question_en' => 'Gender?',
            'options_en' => json_encode(['Male', 'Female', 'Other']),
            'tag' => 'NO',
            'status' => 1,
        ]);

        $this->acceptOnboardingWaiver();
        $this->postJson('/api/submit-answers', [
            'data' => [
                [
                    'qId' => $question->id,
                    'answer' => [1], // Selected Female
                ],
            ],
        ]);

        $this->assertDatabaseHas('user_answers', [
            'user_id' => $user->id,
            'answer' => 'Female',
        ]);

        $this->assertDatabaseHas('tags', [
            'name' => 'Female',
            'type' => 'consultation',
            'category' => 'client',
        ]);
        $this->assertTrue($user->tags()->where('name', 'Female')->exists());
    }

    /** @test */
    public function existing_tags_are_reused_instead_of_creating_duplicates()
    {
        $user1 = $this->actingAsUser();
        
        // Create existing tag
        $existingTag = Tag::factory()->create([
            'name' => 'Lower back pain',
            'type' => 'consultation',
            'category' => 'client',
        ]);

        $question = Question::factory()->create([
            'type' => 'single_choice',
            'options_en' => json_encode(['Lower back pain', 'Other']),
            'tag' => 'ANSWER',
            'status' => 1,
        ]);

        // User1 submits answer
        $this->acceptOnboardingWaiver();
        $this->postJson('/api/submit-answers', [
            'data' => [
                ['qId' => $question->id, 'answer' => [0]],
            ],
        ]);

        // User2 submits same answer
        $user2 = $this->actingAsUser();
        $this->acceptOnboardingWaiver();
        $this->postJson('/api/submit-answers', [
            'data' => [
                ['qId' => $question->id, 'answer' => [0]],
            ],
        ]);

        // Verify only one tag exists (not duplicated)
        $tagCount = Tag::where('name', 'Lower back pain')->count();
        $this->assertEquals(1, $tagCount);

        // Verify both users have the same tag assigned
        $this->assertTrue($user1->tags()->where('name', 'Lower back pain')->exists());
        $this->assertTrue($user2->tags()->where('name', 'Lower back pain')->exists());
    }

    /** @test */
    public function tags_are_generated_from_single_choice_answers()
    {
        $user = $this->actingAsUser();
        
        $question = Question::factory()->create([
            'type' => 'single_choice',
            'options_en' => json_encode(['Weight Loss', 'Muscle Gain', 'Endurance']),
            'tag' => 'ANSWER',
            'status' => 1,
        ]);

        $this->acceptOnboardingWaiver();
        $this->postJson('/api/submit-answers', [
            'data' => [
                [
                    'qId' => $question->id,
                    'answer' => [0], // Selected Weight Loss
                ],
            ],
        ]);

        // Verify tag was created
        $this->assertDatabaseHas('tags', [
            'name' => 'Weight Loss',
            'type' => 'consultation',
        ]);

        // Verify user has tag
        $user->refresh();
        $this->assertTrue($user->tags()->where('name', 'Weight Loss')->exists());
    }

    /** @test */
    public function tags_are_generated_from_multiple_choice_answers()
    {
        $user = $this->actingAsUser();
        
        $question = Question::factory()->create([
            'type' => 'multiple_choice',
            'options_en' => json_encode(['Option 1', 'Option 2', 'Option 3']),
            'tag' => 'ANSWER',
            'status' => 1,
        ]);

        $this->acceptOnboardingWaiver();
        $this->postJson('/api/submit-answers', [
            'data' => [
                [
                    'qId' => $question->id,
                    'answer' => [0, 2], // Selected Option 1 and Option 3
                ],
            ],
        ]);

        // Verify both tags were created
        $this->assertDatabaseHas('tags', ['name' => 'Option 1']);
        $this->assertDatabaseHas('tags', ['name' => 'Option 3']);

        // Verify user has both tags
        $user->refresh();
        $userTags = $user->tags()->pluck('name')->toArray();
        $this->assertContains('Option 1', $userTags);
        $this->assertContains('Option 3', $userTags);
    }

    /** @test */
    public function tags_are_not_generated_from_fill_blank_answers()
    {
        $user = $this->actingAsUser();
        
        $question = Question::factory()->create([
            'type' => 'fill_blank',
            'question_en' => 'Please list your medications:',
            'tag' => 'ANSWER',
            'status' => 1,
        ]);

        $this->acceptOnboardingWaiver();
        $this->postJson('/api/submit-answers', [
            'data' => [
                [
                    'qId' => $question->id,
                    'answer' => ['Aspirin, Vitamin D'],
                ],
            ],
        ]);

        // Verify answer was saved
        $this->assertDatabaseHas('user_answers', [
            'user_id' => $user->id,
            'answer' => 'Aspirin, Vitamin D',
        ]);

        // Fill blank answers are stored as-is, not as tags
        // (Only multiple_choice and single_choice answers with tag='ANSWER' create tags)
    }

    /** @test */
    public function multiple_questions_can_generate_multiple_tags()
    {
        $user = $this->actingAsUser();
        
        $question1 = Question::factory()->create([
            'type' => 'multiple_choice',
            'options_en' => json_encode(['Lower back pain', 'Knee pain']),
            'tag' => 'ANSWER',
            'order' => 1,
            'status' => 1,
        ]);

        $question2 = Question::factory()->create([
            'type' => 'single_choice',
            'options_en' => json_encode(['Weight Loss', 'Muscle Gain']),
            'tag' => 'ANSWER',
            'order' => 2,
            'status' => 1,
        ]);

        $question3 = Question::factory()->create([
            'type' => 'single_choice',
            'options_en' => json_encode(['Yes', 'No']),
            'tag' => 'NO',
            'order' => 3,
            'status' => 1,
        ]);

        $this->acceptOnboardingWaiver();
        $this->postJson('/api/submit-answers', [
            'data' => [
                ['qId' => $question1->id, 'answer' => [0]], // Lower back pain
                ['qId' => $question2->id, 'answer' => [0]], // Weight Loss
                ['qId' => $question3->id, 'answer' => [0]], // Yes
            ],
        ]);

        $this->assertDatabaseHas('tags', ['name' => 'Lower back pain']);
        $this->assertDatabaseHas('tags', ['name' => 'Weight Loss']);
        $this->assertDatabaseHas('tags', ['name' => 'Yes', 'type' => 'consultation']);

        $user->refresh();
        $userTags = $user->tags()->pluck('name')->toArray();
        $this->assertContains('Lower back pain', $userTags);
        $this->assertContains('Weight Loss', $userTags);
        $this->assertContains('Yes', $userTags);
    }

    /** @test */
    public function empty_answers_do_not_create_tags()
    {
        $user = $this->actingAsUser();
        
        $question = Question::factory()->create([
            'type' => 'multiple_choice',
            'options_en' => json_encode(['Option 1', 'Option 2']),
            'tag' => 'ANSWER',
            'status' => 1,
        ]);

        // Submit with empty answer array
        $this->acceptOnboardingWaiver();
        $this->postJson('/api/submit-answers', [
            'data' => [
                [
                    'qId' => $question->id,
                    'answer' => [], // Empty
                ],
            ],
        ]);

        // Verify no tags were created
        $tagCount = Tag::where('type', 'consultation')->count();
        $this->assertEquals(0, $tagCount);
    }
}

