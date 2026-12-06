<?php

namespace Tests\Feature;

use App\Livewire\Member\AvatarModal;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AvatarCropValidationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public_path');
        Storage::fake('local');
    }

    public static function supportedFormats(): array
    {
        return [['jpeg'], ['png'], ['webp']];
    }

    #[DataProvider('supportedFormats')]
    public function test_normal_cropped_images_are_accepted(string $format): void
    {
        $owner = $this->createMember();
        $file = UploadedFile::fake()->image('avatar.'.$format);
        $value = 'data:image/'.$format.';base64,'.base64_encode(file_get_contents($file->getPathname()));

        Livewire::actingAs($owner)->test(AvatarModal::class)
            ->call('saveAvatar', $value)->assertHasNoErrors();

        $this->assertNotNull($owner->fresh()->getFirstMedia('avatar'));
        $this->assertSame([], Storage::disk('local')->allFiles('temp'));
    }

    public function test_invalid_crop_is_rejected_without_replacing_current_avatar(): void
    {
        $owner = $this->createMember();
        $media = $owner->addMedia(UploadedFile::fake()->image('avatar.png'))->toMediaCollection('avatar');

        Livewire::actingAs($owner)->test(AvatarModal::class)
            ->call('saveAvatar', 'data:image/png;base64,'.base64_encode('not an image'))
            ->assertHasErrors(['avatarFile'])
            ->assertSee(__('member.profile.avatar.invalid_crop'));

        $this->assertSame($media->id, $owner->fresh()->getFirstMedia('avatar')->id);
        $this->assertFileExists($media->getPath());
        $this->assertSame([], Storage::disk('local')->allFiles('temp'));
    }

    public function test_dimensions_are_validated_for_member_and_system_crops(): void
    {
        $admin = $this->createAdmin();
        $file = UploadedFile::fake()->image('avatar.png', 4097, 1);
        $value = 'data:image/png;base64,'.base64_encode(file_get_contents($file->getPathname()));

        foreach ([false, true] as $system) {
            Livewire::actingAs($admin)->test(AvatarModal::class)
                ->set('uploadAsSystem', $system)->call('saveAvatar', $value)
                ->assertHasErrors(['avatarFile']);
        }
        $this->assertNull($admin->fresh()->getFirstMedia('avatar'));
    }

    public function test_oversized_encoded_crop_is_rejected_before_decoding_or_writing(): void
    {
        $this->actingAs($this->createMember());
        $component = new AvatarModal;
        $component->mount();

        try {
            $component->saveAvatar('data:image/png;base64,'.str_repeat('A', 14 * 1024 * 1024));
            $this->fail('Oversized cropped image was accepted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('avatarFile', $exception->errors());
            $this->assertSame([], Storage::disk('local')->allFiles('temp'));
        }
    }
}
