<?php

namespace Database\Seeders;

use App\Models\Message;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class MessageSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $teacher = User::where('role', 'teacher')->first();

        if (!$teacher) {
            return;
        }

        $parents = User::where('role', 'parent')->get();

        foreach ($parents as $parent) {
            $body = 'السلام عليكم، أريد الاستفسار عن مواعيد حصص التجويد.';

            $exists = Message::where('sender_id', $parent->id)
                ->where('receiver_id', $teacher->id)
                ->where('body', $body)
                ->exists();

            if ($exists) {
                continue;
            }

            $message = new Message();

            $message->sender_id = $parent->id;
            $message->receiver_id = $teacher->id;
            $message->body = $body;

            $message->save();
        }
    }
}
