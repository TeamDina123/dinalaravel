<?php

namespace Tests;

use App\Models\User;
use App\Models\UserDetail;
use App\Models\UserSetting;
use App\Models\ConsultationForm;
use App\Models\Subscription;
use App\Models\Program;
use App\Models\MealPlan;
use App\Support\OnboardingWaiver;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Laravel\Passport\Passport;

abstract class TestCase extends BaseTestCase
{
    use CreatesApplication, RefreshDatabase, WithFaker;

    /**
     * Setup the test environment.
     */
    protected function setUp(): void
    {
        parent::setUp();
        
        // Install Passport clients for testing (only once)
        if (class_exists(Passport::class) && \DB::table('oauth_clients')->count() === 0) {
            Artisan::call('passport:install', ['--force' => true]);
        }
    }

    /**
     * Create and authenticate a regular user (role = 1)
     */
    protected function actingAsUser(array $attributes = []): User
    {
        $user = User::factory()->create(array_merge([
            'role' => 1,
            'status' => 'active',
        ], $attributes));

        // Create user detail
        UserDetail::factory()->create([
            'user_id' => $user->id,
            'subscription_status' => $attributes['subscription_status'] ?? 'active',
        ]);

        // Create user settings
        UserSetting::factory()->create([
            'user_id' => $user->id,
            'language' => $attributes['language'] ?? 'en',
        ]);

        // Authenticate with Passport
        if (class_exists(Passport::class)) {
            Passport::actingAs($user);
        } else {
            $this->actingAs($user, 'api');
        }

        return $user;
    }

    /**
     * Sign the current onboarding waiver for the authenticated user.
     */
    protected function acceptOnboardingWaiver(): void
    {
        $userId = auth()->id();
        if (!$userId) {
            return;
        }

        $waiver = OnboardingWaiver::status($userId);
        if (!$waiver['required']) {
            return;
        }

        $this->postJson('/api/onboarding/waiver', [
            'version' => $waiver['version'],
            'signed_name' => 'Test Client',
            'accepted' => true,
        ])->assertOk();
    }

    /**
     * Create and authenticate an admin user (role = 2)
     */
    protected function actingAsAdmin(array $attributes = []): User
    {
        $user = User::factory()->create(array_merge([
            'role' => 2,
            'status' => 'active',
        ], $attributes));

        // Create user detail for admin
        UserDetail::factory()->create([
            'user_id' => $user->id,
        ]);

        // Authenticate with Passport
        if (class_exists(Passport::class)) {
            Passport::actingAs($user);
        } else {
            $this->actingAs($user, 'api');
        }

        return $user;
    }

    /**
     * Create a user with active subscription
     */
    protected function createUserWithSubscription(array $userAttributes = [], array $subscriptionAttributes = []): User
    {
        $subscription = Subscription::factory()->create($subscriptionAttributes);
        
        $user = $this->actingAsUser(array_merge([
            'subscription_status' => 'active',
        ], $userAttributes));

        UserDetail::where('user_id', $user->id)->update([
            'subscription' => $subscription->id,
            'subscription_status' => 'active',
        ]);

        return $user->fresh();
    }

    /**
     * Create a user with completed consultation form
     */
    protected function createUserWithConsultation(array $userAttributes = [], array $consultationAttributes = []): User
    {
        $user = $this->actingAsUser($userAttributes);

        ConsultationForm::factory()->create(array_merge([
            'user_id' => $user->id,
            'completed_at' => now(),
        ], $consultationAttributes));

        return $user->fresh();
    }

    /**
     * Create a user with program subscription
     */
    protected function createUserWithProgram(array $userAttributes = [], array $programAttributes = []): User
    {
        $user = $this->createUserWithConsultation($userAttributes);
        
        $program = Program::factory()->create($programAttributes);
        
        \App\Models\ProgramSub::factory()->create([
            'user_id' => $user->id,
            'program_id' => $program->id,
            'status' => 'subscribed',
        ]);

        return $user->fresh();
    }

    /**
     * Create a user with meal plan
     */
    protected function createUserWithMealPlan(array $userAttributes = [], array $mealPlanAttributes = []): User
    {
        $user = $this->createUserWithConsultation($userAttributes);
        
        $mealPlan = MealPlan::factory()->create($mealPlanAttributes);
        
        \App\Models\UserMealPlan::factory()->create([
            'user_id' => $user->id,
            'meal_plan_id' => $mealPlan->id,
            'status' => 'active',
        ]);

        return $user->fresh();
    }

    /**
     * Assert API response structure
     */
    protected function assertApiResponse($response, bool $expectedStatus = true, int $statusCode = 200)
    {
        $response->assertStatus($statusCode);
        $response->assertJsonStructure([
            'status',
            'message',
        ]);

        if ($expectedStatus) {
            $response->assertJson(['status' => true]);
        } else {
            $response->assertJson(['status' => false]);
        }
    }

    /**
     * Assert API success response
     */
    protected function assertApiSuccess($response, int $statusCode = 200)
    {
        $this->assertApiResponse($response, true, $statusCode);
    }

    /**
     * Assert API error response
     */
    protected function assertApiError($response, int $statusCode = 400)
    {
        $this->assertApiResponse($response, false, $statusCode);
    }

    /**
     * Make API request with authentication
     */
    protected function apiGet(string $uri, array $headers = [])
    {
        return $this->getJson("/api/{$uri}", $headers);
    }

    /**
     * Make authenticated API POST request
     */
    protected function apiPost(string $uri, array $data = [], array $headers = [])
    {
        return $this->postJson("/api/{$uri}", $data, $headers);
    }

    /**
     * Make authenticated API PUT request
     */
    protected function apiPut(string $uri, array $data = [], array $headers = [])
    {
        return $this->putJson("/api/{$uri}", $data, $headers);
    }

    /**
     * Make authenticated API DELETE request
     */
    protected function apiDelete(string $uri, array $headers = [])
    {
        return $this->deleteJson("/api/{$uri}", [], $headers);
    }
}
