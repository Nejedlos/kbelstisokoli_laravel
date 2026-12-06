<?php

namespace Tests\Feature;

use App\Models\MediaAsset;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProfileAvatarGalleryTest extends TestCase
{
    public function test_selecting_gallery_avatar_preserves_the_shared_original(): void
    {
        Storage::fake('public_path');
        Storage::fake('media_public');
        $owner = $this->createMember();
        $asset = MediaAsset::create(['title' => 'Club avatar', 'access_level' => 'public', 'is_public' => true]);
        $original = $asset->addMedia(UploadedFile::fake()->image('club.png'))->toMediaCollection('default');
        $originalPath = $original->getPath();
        $originalHash = hash_file('sha256', $originalPath);

        $this->actingAs($owner)->post(route('member.profile.avatar.select'), ['media_asset_id' => $asset->id])
            ->assertRedirect()->assertSessionHasNoErrors();

        $this->assertNotNull($owner->fresh()->getFirstMedia('avatar'));
        $this->assertFileExists($originalPath);
        $this->assertSame($originalHash, hash_file('sha256', $originalPath));
        $this->assertSame($original->id, $asset->fresh()->getFirstMedia('default')->id);
    }
}
