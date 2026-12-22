<?php

namespace Tests\Feature\Tagging;

use App\Models\User;
use App\Models\Question;
use App\Models\Chat;
use App\Models\Tag;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TagIntegrationTest extends TestCase
{
    use RefreshDatabase;

    /** @test */
    public function complete_flow_consultation_answers_to_tags_to_chat_display()
    {
        $admin = $this->actingAsAdmin();
        
        // Step 1: User signs up
        $user = User::factory()->create([
            'role' => 1,
            'status' => 'active',
        ]);
        \App\Models\UserDetail::factory()->create(['user_id' => $user->id]);
        \App\Models\UserSetting::factory()->create(['user_id' => $user->id]);

        // Step 2: User completes consultation form
        $this->actingAs($user);
        
        $question = Question::factory()->create([
            'type' => 'multiple_choice',
            'question_en' => 'What kind of challenges have you been dealing with?',
            'options_en' => json_encode([
                'Lower back pain',
                'Pain in other areas of your body',
                'Low libido',
                'Sleep issues'
            ]),
            'tag' => 'ANSWER',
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

        // Step 3: Verify tags were created
        $this->assertDatabaseHas('tags', ['name' => 'Lower back pain']);
        $this->assertDatabaseHas('tags', ['name' => 'Pain in other areas of your body']);
        $this->assertDatabaseHas('tags', ['name' => 'Low libido']);

        // Step 4: Verify tags are in user profile
        $profileResponse = $this->getJson('/api/userdata');
        $profileData = $profileResponse->json('data');
        $this->assertContains('Lower back pain', $profileData['tags']);
        $this->assertContains('Pain in other areas of your body', $profileData['tags']);
        $this->assertContains('Low libido', $profileData['tags']);

        // Step 5: Create chat
        Chat::factory()->create(['user_id' => $user->id]);

        // Step 6: Verify tags appear in user's chat view
        $chatResponse = $this->getJson('/api/chat-convo');
        $chatData = $chatResponse->json('data');
        $this->assertIsArray($chatData['user_tags']);
        $this->assertContains('Lower back pain', $chatData['user_tags']);

        // Step 7: Admin views chats and sees tags
        $this->actingAs($admin);
        $adminChatsResponse = $this->getJson('/api/cms/all-chats');
        $adminChats = $adminChatsResponse->json('data');
        
        $userChat = collect($adminChats)->firstWhere('user_id', $user->id);
        $this->assertNotNull($userChat);
        $this->assertIsArray($userChat['user_tags']);
        $this->assertContains('Lower back pain', $userChat['user_tags']);
        $this->assertContains('Pain in other areas of your body', $userChat['user_tags']);
        $this->assertContains('Low libido', $userChat['user_tags']);
    }

    /** @test */
    public function admin_can_view_client_tags_via_client_tags_endpoint()
    {
        $admin = $this->actingAsAdmin();
        
        $user = User::factory()->create(['role' => 1, 'status' => 'active']);
        $tag1 = Tag::factory()->create(['name' => 'Lower back pain', 'type' => 'consultation']);
        $tag2 = Tag::factory()->create(['name' => 'Weight Loss', 'type' => 'consultation']);
        $user->tags()->attach([$tag1->id, $tag2->id]);

        $response = $this->getJson("/api/cms/client-tags/{$user->id}");

        $response->assertStatus(200)
            ->assertJsonStructure([
                'status',
                'data' => [
                    'ids',
                    'names',
                ],
            ]);

        $data = $response->json('data');
        $this->assertContains('Lower back pain', $data['names']);
        $this->assertContains('Weight Loss', $data['names']);
    }

    /** @test */
    public function tags_persist_across_multiple_consultation_submissions()
    {
        $user = $this->actingAsUser();
        
        // First consultation submission
        $question1 = Question::factory()->create([
            'type' => 'single_choice',
            'options_en' => json_encode(['Tag 1', 'Tag 2']),
            'tag' => 'ANSWER',
            'order' => 1,
            'status' => 1,
        ]);

        $this->acceptOnboardingWaiver();
        $this->postJson('/api/submit-answers', [
            'data' => [
                ['qId' => $question1->id, 'answer' => [0]], // Tag 1
            ],
        ]);

        $user->refresh();
        $this->assertTrue($user->tags()->where('name', 'Tag 1')->exists());

        // Note: Users cannot submit answers twice, but tags persist
        // This test verifies tags remain after consultation completion
        $profileResponse = $this->getJson('/api/userdata');
        $this->assertContains('Tag 1', $profileResponse->json('data.tags'));
    }

    /** @test */
    public function tags_from_different_question_types_are_all_included()
    {
        $user = $this->actingAsUser();
        
        $question1 = Question::factory()->create([
            'type' => 'multiple_choice',
            'options_en' => json_encode(['Tag 1', 'Tag 2']),
            'tag' => 'ANSWER',
            'order' => 1,
            'status' => 1,
        ]);

        $question2 = Question::factory()->create([
            'type' => 'single_choice',
            'options_en' => json_encode(['Tag 3', 'Tag 4']),
            'tag' => 'ANSWER',
            'order' => 2,
            'status' => 1,
        ]);

        $this->acceptOnboardingWaiver();
        $this->postJson('/api/submit-answers', [
            'data' => [
                ['qId' => $question1->id, 'answer' => [0, 1]], // Tag 1, Tag 2
                ['qId' => $question2->id, 'answer' => [0]], // Tag 3
            ],
        ]);

        $user->refresh();
        $userTags = $user->tags()->pluck('name')->toArray();
        
        $this->assertContains('Tag 1', $userTags);
        $this->assertContains('Tag 2', $userTags);
        $this->assertContains('Tag 3', $userTags);
        $this->assertNotContains('Tag 4', $userTags); // Not selected
    }
}

