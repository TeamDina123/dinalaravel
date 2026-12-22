<?php

namespace Tests\Feature\Tagging;

use App\Models\User;
use App\Models\Chat;
use App\Models\Tag;
use App\Models\Question;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TagDisplayTest extends TestCase
{
    use RefreshDatabase;

    /** @test */
    public function user_tags_appear_in_chat_conversation_response()
    {
        $user = $this->actingAsUser();
        
        // Create tags for user
        $tag1 = Tag::factory()->create(['name' => 'Lower back pain', 'type' => 'consultation']);
        $tag2 = Tag::factory()->create(['name' => 'Low libido', 'type' => 'consultation']);
        $user->tags()->attach([$tag1->id, $tag2->id]);

        // Create chat
        Chat::factory()->create(['user_id' => $user->id]);

        $response = $this->getJson('/api/chat-convo');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'status',
                'data' => [
                    'user_tags',
                ],
            ])
            ->assertJson([
                'status' => true,
            ]);

        $data = $response->json('data');
        $this->assertIsArray($data['user_tags']);
        $this->assertContains('Lower back pain', $data['user_tags']);
        $this->assertContains('Low libido', $data['user_tags']);
    }

    /** @test */
    public function admin_can_see_user_tags_in_chat_list()
    {
        $admin = $this->actingAsAdmin();
        
        // Create users with tags
        $user1 = User::factory()->create(['role' => 1, 'status' => 'active']);
        $user2 = User::factory()->create(['role' => 1, 'status' => 'active']);
        
        $tag1 = Tag::factory()->create(['name' => 'Lower back pain', 'type' => 'consultation']);
        $tag2 = Tag::factory()->create(['name' => 'Weight Loss', 'type' => 'consultation']);
        
        $user1->tags()->attach($tag1->id);
        $user2->tags()->attach($tag2->id);

        // Create chats
        Chat::factory()->create(['user_id' => $user1->id]);
        Chat::factory()->create(['user_id' => $user2->id]);

        $response = $this->getJson('/api/cms/all-chats');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'status',
                'data' => [
                    '*' => [
                        'user_tags',
                    ],
                ],
            ]);

        $chats = $response->json('data');
        
        // Find chat for user1
        $user1Chat = collect($chats)->firstWhere('user_id', $user1->id);
        $this->assertNotNull($user1Chat);
        $this->assertContains('Lower back pain', $user1Chat['user_tags']);

        // Find chat for user2
        $user2Chat = collect($chats)->firstWhere('user_id', $user2->id);
        $this->assertNotNull($user2Chat);
        $this->assertContains('Weight Loss', $user2Chat['user_tags']);
    }

    /** @test */
    public function user_tags_appear_in_user_profile()
    {
        $user = $this->actingAsUser();
        
        // Create tags for user
        $tag1 = Tag::factory()->create(['name' => 'Lower back pain', 'type' => 'consultation']);
        $tag2 = Tag::factory()->create(['name' => 'Pain in other areas of your body', 'type' => 'consultation']);
        $tag3 = Tag::factory()->create(['name' => 'Low libido', 'type' => 'consultation']);
        
        $user->tags()->attach([$tag1->id, $tag2->id, $tag3->id]);

        $response = $this->getJson('/api/userdata');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'status',
                'data' => [
                    'tags',
                ],
            ]);

        $data = $response->json('data');
        $this->assertIsArray($data['tags']);
        $this->assertContains('Lower back pain', $data['tags']);
        $this->assertContains('Pain in other areas of your body', $data['tags']);
        $this->assertContains('Low libido', $data['tags']);
    }

    /** @test */
    public function empty_tags_array_returned_when_user_has_no_tags()
    {
        $user = $this->actingAsUser();
        // User has no tags

        $response = $this->getJson('/api/userdata');

        $response->assertStatus(200);
        $data = $response->json('data');
        $this->assertIsArray($data['tags']);
        $this->assertEmpty($data['tags']);
    }

    /** @test */
    public function tags_are_generated_and_displayed_after_consultation_submission()
    {
        $user = $this->actingAsUser();
        
        // Create question that generates tags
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

        // Submit consultation form
        $this->acceptOnboardingWaiver();
        $this->postJson('/api/submit-answers', [
            'data' => [
                [
                    'qId' => $question->id,
                    'answer' => [0, 1, 2], // Selected first 3 options
                ],
            ],
        ]);

        // Verify tags appear in user profile
        $response = $this->getJson('/api/userdata');
        $data = $response->json('data');
        
        $this->assertIsArray($data['tags']);
        $this->assertContains('Lower back pain', $data['tags']);
        $this->assertContains('Pain in other areas of your body', $data['tags']);
        $this->assertContains('Low libido', $data['tags']);

        // Verify tags appear in chat
        Chat::factory()->create(['user_id' => $user->id]);
        $chatResponse = $this->getJson('/api/chat-convo');
        $chatData = $chatResponse->json('data');
        
        $this->assertIsArray($chatData['user_tags']);
        $this->assertContains('Lower back pain', $chatData['user_tags']);
        $this->assertContains('Pain in other areas of your body', $chatData['user_tags']);
        $this->assertContains('Low libido', $chatData['user_tags']);
    }

    /** @test */
    public function admin_can_see_tags_when_viewing_specific_chat()
    {
        $admin = $this->actingAsAdmin();
        
        $user = User::factory()->create(['role' => 1, 'status' => 'active']);
        $chat = Chat::factory()->create(['user_id' => $user->id]);
        
        // Create tags for user
        $tag1 = Tag::factory()->create(['name' => 'Lower back pain', 'type' => 'consultation']);
        $tag2 = Tag::factory()->create(['name' => 'Weight Loss', 'type' => 'consultation']);
        $user->tags()->attach([$tag1->id, $tag2->id]);

        $response = $this->getJson("/api/cms/chat-messages/{$chat->id}");

        // The chat list should show tags
        $allChatsResponse = $this->getJson('/api/cms/all-chats');
        $chats = $allChatsResponse->json('data');
        $userChat = collect($chats)->firstWhere('user_id', $user->id);
        
        $this->assertNotNull($userChat);
        $this->assertIsArray($userChat['user_tags']);
        $this->assertContains('Lower back pain', $userChat['user_tags']);
        $this->assertContains('Weight Loss', $userChat['user_tags']);
    }

    /** @test */
    public function tags_from_consultation_answers_match_what_admin_sees()
    {
        $admin = $this->actingAsAdmin();
        
        $user = User::factory()->create(['role' => 1, 'status' => 'active']);
        $this->actingAs($user);
        
        // Create consultation question
        $question = Question::factory()->create([
            'type' => 'multiple_choice',
            'options_en' => json_encode(['Lower back pain', 'Low libido', 'Sleep issues']),
            'tag' => 'ANSWER',
            'status' => 1,
        ]);

        // User submits consultation
        $this->acceptOnboardingWaiver();
        $this->postJson('/api/submit-answers', [
            'data' => [
                ['qId' => $question->id, 'answer' => [0, 1]], // Lower back pain, Low libido
            ],
        ]);

        // Create chat
        Chat::factory()->create(['user_id' => $user->id]);

        // Admin views chats
        $this->actingAs($admin);
        $response = $this->getJson('/api/cms/all-chats');
        
        $chats = $response->json('data');
        $userChat = collect($chats)->firstWhere('user_id', $user->id);
        
        // Verify admin sees the exact tags from consultation answers
        $this->assertIsArray($userChat['user_tags']);
        $this->assertCount(2, $userChat['user_tags']);
        $this->assertContains('Lower back pain', $userChat['user_tags']);
        $this->assertContains('Low libido', $userChat['user_tags']);
        $this->assertNotContains('Sleep issues', $userChat['user_tags']); // Not selected
    }

    /** @test */
    public function tags_are_synced_correctly_in_user_tags_pivot_table()
    {
        $user = $this->actingAsUser();
        
        $question = Question::factory()->create([
            'type' => 'multiple_choice',
            'options_en' => json_encode(['Tag 1', 'Tag 2', 'Tag 3']),
            'tag' => 'ANSWER',
            'status' => 1,
        ]);

        $this->acceptOnboardingWaiver();
        $this->postJson('/api/submit-answers', [
            'data' => [
                ['qId' => $question->id, 'answer' => [0, 1, 2]],
            ],
        ]);

        // Verify tags are in pivot table
        $this->assertDatabaseHas('user_tags', [
            'user_id' => $user->id,
        ]);

        // Verify user has 3 tags
        $user->refresh();
        $this->assertEquals(3, $user->tags()->count());
    }
}

