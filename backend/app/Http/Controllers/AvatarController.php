<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Profile pictures (R1). The upload is decoded and re-encoded by GD as a 256×256 WebP, which drops
 * metadata such as GPS position and anything that is not an image. Files get a random name and are
 * served without a token so <img> tags work; nothing else is reachable through that route.
 */
class AvatarController
{
    private const SIZE = 256;

    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'avatar' => ['required', 'file', 'max:2048', 'mimes:jpg,jpeg,png,webp'],
        ], [
            'avatar.max' => 'Ảnh đại diện tối đa 2 MB.',
            'avatar.mimes' => 'Ảnh đại diện phải là JPG, PNG hoặc WebP.',
        ]);
        $source = @imagecreatefromstring((string) file_get_contents($request->file('avatar')->getRealPath()));
        if ($source === false) {
            return response()->json(['message' => 'Không đọc được ảnh. Hãy chọn một ảnh JPG, PNG hoặc WebP khác.', 'errors' => ['avatar' => ['Không đọc được ảnh.']]], 422);
        }
        // Centre crop to a square, then scale.
        $width = imagesx($source);
        $height = imagesy($source);
        $side = min($width, $height);
        $avatar = imagecreatetruecolor(self::SIZE, self::SIZE);
        imagealphablending($avatar, false);
        imagesavealpha($avatar, true);
        imagecopyresampled($avatar, $source, 0, 0, intdiv($width - $side, 2), intdiv($height - $side, 2), self::SIZE, self::SIZE, $side, $side);
        ob_start();
        imagewebp($avatar, null, 85);
        $bytes = (string) ob_get_clean();
        imagedestroy($source);
        imagedestroy($avatar);

        $user = $request->user();
        $file = bin2hex(random_bytes(16)).'.webp';
        Storage::disk('local')->put('avatars/'.$file, $bytes);
        if ($user->avatar_path) {
            Storage::disk('local')->delete('avatars/'.$user->avatar_path);
        }
        $user->update(['avatar_path' => $file]);

        return response()->json(['user' => $user->fresh(), 'message' => 'Đã cập nhật ảnh đại diện.']);
    }

    public function destroy(Request $request): JsonResponse
    {
        $user = $request->user();
        if ($user->avatar_path) {
            Storage::disk('local')->delete('avatars/'.$user->avatar_path);
            $user->update(['avatar_path' => null]);
        }

        return response()->json(['user' => $user->fresh(), 'message' => 'Đã gỡ ảnh đại diện.']);
    }

    public function show(string $file): BinaryFileResponse
    {
        abort_unless(preg_match('/^[a-f0-9]{32}\.webp$/', $file) === 1 && Storage::disk('local')->exists('avatars/'.$file), 404);

        return response()->file(Storage::disk('local')->path('avatars/'.$file), [
            'Content-Type' => 'image/webp',
            // The name changes with every upload, so the file never changes in place.
            'Cache-Control' => 'public, max-age=31536000, immutable',
        ]);
    }
}
