<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Profile pictures and profile covers. An upload is decoded and re-encoded by GD as WebP (avatar 256×256,
 * cover 1200×300), which drops metadata such as GPS position and anything that is not an image. Files get a
 * random name and are served without a token so <img> tags work; nothing else is reachable through that route.
 */
class AvatarController
{
    private const AVATAR = [256, 256];

    private const COVER = [1200, 300];

    public function store(Request $request): JsonResponse
    {
        $file = $this->encode($request, 'avatar', self::AVATAR);
        if ($file instanceof JsonResponse) {
            return $file;
        }
        $user = $request->user();
        $this->delete($user->avatar_path);
        $user->update(['avatar_path' => $file]);

        return response()->json(['user' => $user->fresh(), 'message' => 'Đã cập nhật ảnh đại diện.']);
    }

    public function destroy(Request $request): JsonResponse
    {
        $user = $request->user();
        $this->delete($user->avatar_path);
        $user->update(['avatar_path' => null]);

        return response()->json(['user' => $user->fresh(), 'message' => 'Đã gỡ ảnh đại diện.']);
    }

    public function storeCover(Request $request): JsonResponse
    {
        $file = $this->encode($request, 'cover', self::COVER);
        if ($file instanceof JsonResponse) {
            return $file;
        }
        $user = $request->user();
        $profile = $user->profile ?? [];
        $this->delete($profile['cover_path'] ?? null);
        $user->update(['profile' => [...$profile, 'cover_path' => $file]]);

        return response()->json(['user' => $user->fresh(), 'message' => 'Đã cập nhật ảnh bìa.']);
    }

    public function destroyCover(Request $request): JsonResponse
    {
        $user = $request->user();
        $profile = $user->profile ?? [];
        $this->delete($profile['cover_path'] ?? null);
        unset($profile['cover_path']);
        $user->update(['profile' => $profile]);

        return response()->json(['user' => $user->fresh(), 'message' => 'Đã gỡ ảnh bìa.']);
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

    /** Centre-crop the uploaded field to the target ratio, scale, save as WebP; returns the file name. */
    private function encode(Request $request, string $field, array $size): string|JsonResponse
    {
        $label = $field === 'cover' ? 'Ảnh bìa' : 'Ảnh đại diện';
        $limitKb = $field === 'cover' ? 4096 : 2048;
        $request->validate([
            $field => ['required', 'file', "max:{$limitKb}", 'mimes:jpg,jpeg,png,webp'],
        ], [
            "{$field}.max" => "{$label} tối đa ".($limitKb / 1024).' MB.',
            "{$field}.mimes" => "{$label} phải là JPG, PNG hoặc WebP.",
        ]);
        $source = @imagecreatefromstring((string) file_get_contents($request->file($field)->getRealPath()));
        if ($source === false) {
            return response()->json(['message' => 'Không đọc được ảnh. Hãy chọn một ảnh JPG, PNG hoặc WebP khác.', 'errors' => [$field => ['Không đọc được ảnh.']]], 422);
        }
        [$targetWidth, $targetHeight] = $size;
        $width = imagesx($source);
        $height = imagesy($source);
        $cropWidth = min($width, (int) round($height * $targetWidth / $targetHeight));
        $cropHeight = min($height, (int) round($width * $targetHeight / $targetWidth));
        $image = imagecreatetruecolor($targetWidth, $targetHeight);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagecopyresampled($image, $source, 0, 0, intdiv($width - $cropWidth, 2), intdiv($height - $cropHeight, 2), $targetWidth, $targetHeight, $cropWidth, $cropHeight);
        ob_start();
        imagewebp($image, null, 85);
        $bytes = (string) ob_get_clean();
        imagedestroy($source);
        imagedestroy($image);
        $file = bin2hex(random_bytes(16)).'.webp';
        Storage::disk('local')->put('avatars/'.$file, $bytes);

        return $file;
    }

    private function delete(?string $file): void
    {
        if ($file) {
            Storage::disk('local')->delete('avatars/'.$file);
        }
    }
}
