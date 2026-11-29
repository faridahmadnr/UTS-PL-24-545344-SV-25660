<?php

namespace App\Http\Controllers;

use App\Models\ReadingList;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class ReadingListController extends Controller
{
    /**
     * Ambil daftar bacaan pribadi pengguna yang sedang login.
     */
    public function index(Request $request): JsonResponse
    {
        $items = ReadingList::with('book:id,title,author,year')
            ->where('user_id', $request->user()->id)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get()
            ->map(fn (ReadingList $item) => [
                'id'         => $item->id,
                'book_id'    => $item->book_id,
                'note'       => $item->note,
                'created_at' => $item->created_at,
                'book'       => $item->book ? [
                    'id'     => $item->book->id,
                    'title'  => $item->book->title,
                    'author' => $item->book->author,
                    'year'   => $item->book->year,
                ] : null,
            ]);

        return response()->json([
            'data' => $items,
        ], 200);
    }

    /**
     * Tambahkan buku ke daftar bacaan pribadi pengguna yang sedang login.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'book_id' => ['required', 'integer', 'exists:books,id'],
            'note'    => ['nullable', 'string', 'max:255'],
        ], [
            'book_id.exists' => 'Buku dengan ID tersebut tidak ditemukan.',
            'note.max'       => 'Panjang catatan maksimal 255 karakter.',
        ]);

        $userId = $request->user()->id;

        try {
            $result = DB::transaction(function () use ($userId, $validated) {
                User::whereKey($userId)->lockForUpdate()->first();

                $isDuplicate = ReadingList::where('user_id', $userId)
                    ->where('book_id', $validated['book_id'])
                    ->exists();

                if ($isDuplicate) {
                    return response()->json([
                        'message' => 'Buku sudah ada di daftar bacaan Anda.',
                        'errors'  => [
                            'book_id' => ['Buku ini sudah tersimpan di daftar bacaan Anda.'],
                        ],
                    ], 422);
                }

                $currentCount = ReadingList::where('user_id', $userId)->count();
                if ($currentCount >= 3) {
                    return response()->json([
                        'message' => 'Batas maksimal 3 buku di daftar bacaan telah tercapai.',
                        'errors'  => [
                            'quota' => ['Anda hanya dapat menyimpan maksimal 3 buku di daftar bacaan.'],
                        ],
                    ], 422);
                }

                $item = ReadingList::create([
                    'user_id' => $userId,
                    'book_id' => $validated['book_id'],
                    'note'    => $validated['note'] ?? null,
                ]);

                $item->load('book:id,title,author,year');

                return response()->json([
                    'message' => 'Buku berhasil ditambahkan ke daftar bacaan.',
                    'data'    => [
                        'id'         => $item->id,
                        'book_id'    => $item->book_id,
                        'note'       => $item->note,
                        'created_at' => $item->created_at,
                        'book'       => $item->book ? [
                            'id'     => $item->book->id,
                            'title'  => $item->book->title,
                            'author' => $item->book->author,
                            'year'   => $item->book->year,
                        ] : null,
                    ],
                ], 201);
            });

            return $result;
        } catch (UniqueConstraintViolationException $e) {
            return response()->json([
                'message' => 'Buku sudah ada di daftar bacaan Anda.',
                'errors'  => [
                    'book_id' => ['Buku ini sudah tersimpan di daftar bacaan Anda.'],
                ],
            ], 422);
        }
    }

    /**
     * Hapus item dari daftar bacaan pribadi milik pengguna yang sedang login.
     */
    public function destroy(Request $request, string $id): JsonResponse|Response
    {
        $item = ReadingList::where('user_id', $request->user()->id)
            ->where('id', $id)
            ->first();

        if (! $item) {
            return response()->json([
                'message' => 'Item daftar bacaan tidak ditemukan.',
            ], 404);
        }

        $item->delete();

        return response()->noContent();
    }
}
