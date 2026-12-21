<?php

namespace App\Http\Controllers;

use App\Models\CompanySettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class PwaController extends Controller
{
    public function manifest(): JsonResponse
    {
        $brand = CompanySettings::query()->first();
        $version = $brand?->brandingVersion() ?? '1';

        return response()->json([
            'id' => '/',
            'name' => $brand?->name ?: config('app.name'),
            'short_name' => $brand?->short_name ?: mb_substr($brand?->name ?: config('app.name'), 0, 20),
            'lang' => 'pl',
            'start_url' => route('pwa.open', [], false),
            'scope' => '/',
            'display' => 'standalone',
            'background_color' => '#F4F1EA',
            'theme_color' => $brand?->primaryColor() ?? '#1A4D3A',
            'icons' => array_map(fn (int $size): array => [
                'src' => route('pwa.icon', ['size' => $size, 'v' => $version], false),
                'sizes' => "{$size}x{$size}",
                'type' => 'image/png',
                'purpose' => 'any maskable',
            ], [192, 512]),
        ], 200, [
            'Content-Type' => 'application/manifest+json',
            'Cache-Control' => 'no-cache',
        ]);
    }

    public function open(Request $request): RedirectResponse
    {
        return redirect()->route($request->user()?->hasRole(['client_admin', 'client_user'])
            ? 'client.dashboard' : CompanySettings::staffLandingRoute());
    }

    public function install(): View
    {
        return view('pwa.install');
    }

    public function icon(int $size): Response
    {
        abort_unless(in_array($size, [32, 180, 192, 512], true), 404);
        $brand = CompanySettings::query()->first();
        $binary = $brand?->logo_data ? base64_decode($brand->logo_data, true) : false;
        if (! $binary && $brand?->logo_path && Storage::disk('public')->exists($brand->logo_path)) {
            $binary = Storage::disk('public')->get($brand->logo_path);
        }
        $dimensions = $binary ? @getimagesizefromstring($binary) : false;
        $logo = $dimensions && $dimensions[0] <= 4096 && $dimensions[1] <= 4096
            ? @imagecreatefromstring($binary) : false;
        $canvas = imagecreatetruecolor($size, $size);
        $rgb = str_split(substr($brand?->primaryColor() ?? '#1A4D3A', 1), 2);
        $color = imagecolorallocate($canvas, hexdec($rgb[0]), hexdec($rgb[1]), hexdec($rgb[2]));
        $backgroundRgb = str_split(substr($brand?->logoBackgroundColor() ?? '#FFFFFF', 1), 2);
        $background = imagecolorallocate($canvas, hexdec($backgroundRgb[0]), hexdec($backgroundRgb[1]), hexdec($backgroundRgb[2]));
        imagefill($canvas, 0, 0, $logo ? $background : $color);
        // Keep the entire logo inside the safe area of Android's adaptive icons.
        if ($logo) {
            $scale = ($size * 0.68) / max(imagesx($logo), imagesy($logo));
            $width = (int) round(imagesx($logo) * $scale);
            $height = (int) round(imagesy($logo) * $scale);
            imagecopyresampled($canvas, $logo, (int) (($size - $width) / 2), (int) (($size - $height) / 2), 0, 0, $width, $height, imagesx($logo), imagesy($logo));
            imagedestroy($logo);
        } else {
            $label = substr(CompanySettings::normalizeShortName($brand?->short_name, $brand?->name), 0, 4);
            $text = imagecreatetruecolor(40, 20);
            imagefill($text, 0, 0, imagecolorallocate($text, hexdec($rgb[0]), hexdec($rgb[1]), hexdec($rgb[2])));
            imagestring($text, 5, (int) ((40 - strlen($label) * 9) / 2), 2, $label, imagecolorallocate($text, 255, 255, 255));
            imagecopyresampled($canvas, $text, (int) ($size * 0.2), (int) ($size * 0.35), 0, 0, (int) ($size * 0.6), (int) ($size * 0.3), 40, 20);
            imagedestroy($text);
        }
        ob_start();
        imagepng($canvas);
        $png = (string) ob_get_clean();
        imagedestroy($canvas);

        return response($png, 200, ['Content-Type' => 'image/png', 'Cache-Control' => 'public, max-age=3600']);
    }
}
