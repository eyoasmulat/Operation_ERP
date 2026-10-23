<?php

namespace App\Services\Chat;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * Stores chat files on the private disk under a random name. The name the sender typed is kept
 * only for display and for the download header, after being cleaned.
 */
final class ChatAttachmentService
{
    /**
     * Writes the files to the private disk. If one fails, the ones already written are removed.
     *
     * @param  list<UploadedFile>  $files
     * @return list<array{disk: string, path: string, name: string, mime: ?string, size: int}>
     */
    public function storeFiles(Conversation $conversation, array $files): array
    {
        $disk = (string) config('chat.attachments.disk', 'local');
        $stored = [];

        try {
            foreach ($files as $file) {
                // Read the details first: they describe what the sender uploaded.
                $name = self::cleanName($file->getClientOriginalName());
                $mime = $file->getMimeType();
                $size = (int) $file->getSize();

                // store() picks a random name; the sender's name never touches the path.
                $path = $file->store('chat-attachments/'.$conversation->getKey(), $disk);

                if ($path === false) {
                    throw new RuntimeException('The file could not be stored.');
                }

                $stored[] = ['disk' => $disk, 'path' => $path, 'name' => $name, 'mime' => $mime, 'size' => $size];
            }
        } catch (Throwable $e) {
            $this->discard($stored);

            throw $e;
        }

        return $stored;
    }

    /**
     * Records the files for a message. Call it inside the same transaction that creates the message.
     *
     * @param  list<array{disk: string, path: string, name: string, mime: ?string, size: int}>  $stored
     */
    public function attach(Message $message, array $stored, User $actor): void
    {
        foreach ($stored as $item) {
            $message->attachments()->create([
                'uploaded_by' => $actor->getKey(),
                'disk' => $item['disk'],
                'path' => $item['path'],
                'original_name' => $item['name'],
                'mime_type' => $item['mime'],
                'size' => $item['size'],
            ]);
        }
    }

    /**
     * Removes files that were written but whose message was not saved.
     *
     * @param  list<array{disk: string, path: string}>  $stored
     */
    public function discard(array $stored): void
    {
        foreach ($stored as $item) {
            Storage::disk($item['disk'])->delete($item['path']);
        }
    }

    /**
     * A display name that is safe to show and to put in a download header: no folders, no control
     * characters, no right-to-left override tricks ("invoice-fdp.exe" shown as "invoice-exe.pdf"), and a sane length.
     */
    public static function cleanName(string $name): string
    {
        $name = basename(str_replace('\\', '/', $name));
        $name = preg_replace('/[\x00-\x1F\x7F\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', '', $name) ?? '';
        $name = trim(preg_replace('/\s+/u', ' ', $name) ?? '');

        if (mb_strlen($name) > 150) {
            $extension = pathinfo($name, PATHINFO_EXTENSION);
            $name = mb_substr(pathinfo($name, PATHINFO_FILENAME), 0, 130).($extension !== '' ? '.'.mb_substr($extension, 0, 10) : '');
        }

        return in_array($name, ['', '.', '..'], true) ? 'file' : $name;
    }
}
