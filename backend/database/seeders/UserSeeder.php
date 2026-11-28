<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class UserSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
      User::factory()->count(3)->create(['role' => 'teacher']);
      $parents = User::factory()->count(2)->create(['role' => 'parent']);
      User::factory()->count(3)->state(fn () => [
            'date_of_birth' => fake()
                ->dateTimeBetween('-16 years', '-5 years')
                ->format('Y-m-d'),
        ])->create(['role' => 'student' , 'parent_id'=> $parents[0]->id]);
      User::factory()->count(2)->state(fn () => [
            'date_of_birth' => fake()
                ->dateTimeBetween('-16 years', '-5 years')
                ->format('Y-m-d'),
        ])->create(['role' => 'student' , 'parent_id'=> $parents[1]->id]);
    }
}
