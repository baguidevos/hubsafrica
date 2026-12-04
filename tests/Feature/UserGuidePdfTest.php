<?php

use App\Models\User;
use App\Services\UserGuideCatalog;

test('authenticated user can preview available pdf guides inline', function (string $panel, string $expectedFilename) {
    $user = User::factory()->create();

    $response = $this->actingAs($user)
        ->get(route('user-guides.preview', ['panel' => $panel]));

    $response->assertOk();
    $response->assertHeader('Content-Type', 'application/pdf');
    expect((string) $response->headers->get('Content-Disposition'))
        ->toContain('inline')
        ->toContain($expectedFilename);
})->with([
    'sae' => ['sae', 'Guide-Responsable-SAE-Hubs-Africa.pdf'],
    'entrepreneur' => ['entrepreneur', 'Guide-Entrepreneur-Hubs-Africa.pdf'],
]);

test('authenticated user can download available pdf guides as attachment', function (string $panel, string $expectedFilename) {
    $user = User::factory()->create();

    $response = $this->actingAs($user)
        ->get(route('user-guides.download', ['panel' => $panel]));

    $response->assertOk();
    $response->assertHeader('Content-Type', 'application/pdf');
    expect((string) $response->headers->get('Content-Disposition'))
        ->toContain('attachment')
        ->toContain($expectedFilename);
})->with([
    'sae' => ['sae', 'Guide-Responsable-SAE-Hubs-Africa.pdf'],
    'entrepreneur' => ['entrepreneur', 'Guide-Entrepreneur-Hubs-Africa.pdf'],
]);

test('guest is redirected to login when accessing user guide pdf routes', function (string $routeName) {
    $response = $this->get(route($routeName, ['panel' => 'sae']));

    $response->assertRedirect(route('filament.entrepreneur.auth.login'));
})->with([
    'preview' => ['user-guides.preview'],
    'download' => ['user-guides.download'],
]);

test('authenticated user receives 404 when panel pdf does not exist or panel is unknown', function (string $routeName, string $panel) {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route($routeName, ['panel' => $panel]))
        ->assertNotFound();
})->with([
    'coach preview without pdf' => ['user-guides.preview', 'coach'],
    'coach download without pdf' => ['user-guides.download', 'coach'],
    'admin preview without pdf' => ['user-guides.preview', 'hubs-hq'],
    'unknown panel preview' => ['user-guides.preview', 'inconnu'],
    'unknown panel download' => ['user-guides.download', 'inconnu'],
]);

test('catalog automatically enables coach guide once guide-coach.pdf exists on disk', function () {
    $tempDirectory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'hubsafrica-guides-'.uniqid();
    mkdir($tempDirectory, 0777, true);
    $coachPdfPath = $tempDirectory.DIRECTORY_SEPARATOR.'guide-coach.pdf';

    try {
        $catalog = new UserGuideCatalog($tempDirectory);

        expect($catalog->findAvailableForPanel('coach'))->toBeNull();

        file_put_contents($coachPdfPath, '%PDF-1.4 sample content');

        $coachGuide = $catalog->findAvailableForPanel('coach');

        expect($coachGuide)->not->toBeNull()
            ->and($coachGuide['is_available'])->toBeTrue()
            ->and($coachGuide['download_filename'])->toBe('Guide-Coach-Hubs-Africa.pdf')
            ->and($coachGuide['formatted_size'])->not->toBeNull();
    } finally {
        if (is_file($coachPdfPath)) {
            unlink($coachPdfPath);
        }
        if (is_dir($tempDirectory)) {
            rmdir($tempDirectory);
        }
    }
});
