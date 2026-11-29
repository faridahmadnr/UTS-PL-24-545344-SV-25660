<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\ReadingList;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ReadingListTest extends TestCase
{
    use RefreshDatabase;

    public function test_unauthenticated_user_cannot_access_reading_list_endpoints(): void
    {
        $this->getJson('/api/reading-list')->assertStatus(401);
        $this->postJson('/api/reading-list', ['book_id' => 1])->assertStatus(401);
        $this->deleteJson('/api/reading-list/1')->assertStatus(401);
    }

    public function test_authenticated_user_gets_empty_array_when_reading_list_is_empty(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $response = $this->getJson('/api/reading-list');

        $response->assertStatus(200)
            ->assertExactJson(['data' => []]);
    }

    public function test_get_reading_list_returns_only_own_items_ordered_by_created_at_desc_then_id_desc(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        $books = Book::factory()->count(4)->create();
        $now = now();

        $older = ReadingList::factory()->create([
            'user_id'    => $user->id,
            'book_id'    => $books[0]->id,
            'created_at' => $now->copy()->subMinutes(10),
            'updated_at' => $now->copy()->subMinutes(10),
        ]);

        $sameTimeFirst = ReadingList::factory()->create([
            'user_id'    => $user->id,
            'book_id'    => $books[1]->id,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $sameTimeSecond = ReadingList::factory()->create([
            'user_id'    => $user->id,
            'book_id'    => $books[2]->id,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        ReadingList::factory()->create([
            'user_id' => $otherUser->id,
            'book_id' => $books[3]->id,
        ]);

        Sanctum::actingAs($user);

        $response = $this->getJson('/api/reading-list');

        $response->assertStatus(200)
            ->assertJsonCount(3, 'data');

        $returnedIds = array_column($response->json('data'), 'id');
        $this->assertSame([$sameTimeSecond->id, $sameTimeFirst->id, $older->id], $returnedIds);
    }

    public function test_authenticated_user_can_add_book_with_and_without_note(): void
    {
        $user = User::factory()->create();
        $bookWithNote = Book::factory()->create();
        $bookWithoutNote = Book::factory()->create();

        Sanctum::actingAs($user);

        $this->postJson('/api/reading-list', [
            'book_id' => $bookWithNote->id,
            'note'    => 'Prioritas bacaan minggu ini',
        ])
            ->assertStatus(201)
            ->assertJsonPath('data.book_id', $bookWithNote->id)
            ->assertJsonPath('data.note', 'Prioritas bacaan minggu ini');

        $this->postJson('/api/reading-list', [
            'book_id' => $bookWithoutNote->id,
        ])
            ->assertStatus(201)
            ->assertJsonPath('data.book_id', $bookWithoutNote->id)
            ->assertJsonPath('data.note', null);

        $this->assertDatabaseCount('reading_lists', 2);
    }

    public function test_post_fails_with_422_when_book_id_does_not_exist(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $response = $this->postJson('/api/reading-list', [
            'book_id' => 999999,
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['book_id']);
    }

    public function test_post_fails_with_422_when_book_is_duplicate_for_same_user(): void
    {
        $user = User::factory()->create();
        $book = Book::factory()->create();

        ReadingList::factory()->create([
            'user_id' => $user->id,
            'book_id' => $book->id,
        ]);

        Sanctum::actingAs($user);

        $response = $this->postJson('/api/reading-list', [
            'book_id' => $book->id,
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['book_id']);
    }

    public function test_post_accepts_note_with_255_chars_and_rejects_256_chars_with_422(): void
    {
        $user = User::factory()->create();
        $bookValid = Book::factory()->create();
        $bookInvalid = Book::factory()->create();

        Sanctum::actingAs($user);

        $this->postJson('/api/reading-list', [
            'book_id' => $bookValid->id,
            'note'    => str_repeat('a', 255),
        ])->assertStatus(201);

        $this->postJson('/api/reading-list', [
            'book_id' => $bookInvalid->id,
            'note'    => str_repeat('b', 256),
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['note']);
    }

    public function test_post_rejects_fourth_book_with_422_quota_error(): void
    {
        $user = User::factory()->create();
        $books = Book::factory()->count(4)->create();

        foreach ([0, 1, 2] as $index) {
            ReadingList::factory()->create([
                'user_id' => $user->id,
                'book_id' => $books[$index]->id,
            ]);
        }

        Sanctum::actingAs($user);

        $response = $this->postJson('/api/reading-list', [
            'book_id' => $books[3]->id,
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['quota']);
    }

    public function test_post_duplicate_book_when_list_is_full_returns_book_id_error_without_quota_error(): void
    {
        $user = User::factory()->create();
        $books = Book::factory()->count(3)->create();

        foreach ($books as $book) {
            ReadingList::factory()->create([
                'user_id' => $user->id,
                'book_id' => $book->id,
            ]);
        }

        Sanctum::actingAs($user);

        $response = $this->postJson('/api/reading-list', [
            'book_id' => $books[0]->id,
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['book_id'])
            ->assertJsonMissingValidationErrors(['quota']);
    }

    public function test_user_can_delete_own_reading_list_item_and_add_new_book_afterwards(): void
    {
        $user = User::factory()->create();
        $books = Book::factory()->count(4)->create();

        $items = [];
        foreach ([0, 1, 2] as $index) {
            $items[] = ReadingList::factory()->create([
                'user_id' => $user->id,
                'book_id' => $books[$index]->id,
            ]);
        }

        Sanctum::actingAs($user);

        $this->deleteJson('/api/reading-list/' . $items[0]->id)
            ->assertStatus(204);

        $this->assertDatabaseMissing('reading_lists', ['id' => $items[0]->id]);

        $this->postJson('/api/reading-list', [
            'book_id' => $books[3]->id,
        ])->assertStatus(201);
    }

    public function test_delete_returns_404_when_deleting_another_users_item(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $book = Book::factory()->create();

        $otherItem = ReadingList::factory()->create([
            'user_id' => $otherUser->id,
            'book_id' => $book->id,
        ]);

        Sanctum::actingAs($user);

        $this->deleteJson('/api/reading-list/' . $otherItem->id)
            ->assertStatus(404)
            ->assertJsonPath('message', 'Item daftar bacaan tidak ditemukan.');

        $this->assertDatabaseHas('reading_lists', ['id' => $otherItem->id]);
    }

    public function test_delete_returns_404_when_item_id_does_not_exist(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->deleteJson('/api/reading-list/999999')
            ->assertStatus(404)
            ->assertJsonPath('message', 'Item daftar bacaan tidak ditemukan.');
    }

    public function test_deleting_book_from_catalog_cascades_to_reading_lists(): void
    {
        $user = User::factory()->create();
        $book = Book::factory()->create();

        $item = ReadingList::factory()->create([
            'user_id' => $user->id,
            'book_id' => $book->id,
        ]);

        $book->delete();

        $this->assertDatabaseMissing('reading_lists', ['id' => $item->id]);
    }
}
