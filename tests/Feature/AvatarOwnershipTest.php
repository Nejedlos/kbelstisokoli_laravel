<?php

namespace Tests\Feature;

use App\Livewire\Member\AvatarModal;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AvatarOwnershipTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public_path');
        Storage::fake('local');
    }

    public static function rolesWithoutUserManagement(): array
    {
        return [['coach'], ['editor']];
    }

    #[DataProvider('rolesWithoutUserManagement')]
    public function test_panel_access_does_not_grant_another_users_avatar_management(string $role): void
    {
        $actor = User::factory()->create(['is_active' => true]);
        $actor->assignRole($role);
        $owner = $this->createMember();
        $media = $owner->addMedia(UploadedFile::fake()->image('avatar.png'))->toMediaCollection('avatar');

        $this->assertTrue($actor->canAccessAdmin());
        $this->assertFalse($actor->can('update', $owner));

        Livewire::actingAs($actor)->test(AvatarModal::class, ['userId' => $owner->id])
            ->call('deleteAvatar')->assertForbidden();
        Livewire::actingAs($actor)->test(AvatarModal::class, ['userId' => $owner->id])
            ->call('saveAvatar', $this->imageData())->assertForbidden();

        $this->assertSame($media->id, $owner->fresh()->getFirstMedia('avatar')->id);
        $this->assertFileExists($media->getPath());
    }

    public function test_owner_can_save_and_delete_own_avatar(): void
    {
        $owner = $this->createMember();
        Livewire::actingAs($owner)->test(AvatarModal::class)
            ->call('saveAvatar', $this->imageData())->assertSuccessful()->assertHasNoErrors();
        $this->assertNotNull($owner->fresh()->getFirstMedia('avatar'));

        Livewire::actingAs($owner)->test(AvatarModal::class)
            ->call('deleteAvatar')->assertSuccessful();
        $this->assertNull($owner->fresh()->getFirstMedia('avatar'));
    }

    public function test_user_manager_can_manage_another_users_avatar(): void
    {
        $admin = $this->createAdmin();
        $owner = $this->createMember();
        Livewire::actingAs($admin)->test(AvatarModal::class, ['userId' => $owner->id])
            ->call('saveAvatar', $this->imageData())->assertSuccessful()->assertHasNoErrors();
        $this->assertNotNull($owner->fresh()->getFirstMedia('avatar'));

        Livewire::actingAs($admin)->test(AvatarModal::class, ['userId' => $owner->id])
            ->call('deleteAvatar')->assertSuccessful();
        $this->assertNull($owner->fresh()->getFirstMedia('avatar'));
    }

    public function test_missing_target_does_not_fall_back_to_current_users_avatar(): void
    {
        $owner = $this->createMember();
        $media = $owner->addMedia(UploadedFile::fake()->image('avatar.png'))->toMediaCollection('avatar');

        Livewire::actingAs($owner)->test(AvatarModal::class, ['userId' => $owner->id + 1000])
            ->call('deleteAvatar')->assertNotFound();

        $this->assertSame($media->id, $owner->fresh()->getFirstMedia('avatar')->id);
    }

    private function imageData(): string
    {
        $file = UploadedFile::fake()->image('avatar.png');

        return 'data:image/png;base64,'.base64_encode(file_get_contents($file->getPathname()));
    }
}
