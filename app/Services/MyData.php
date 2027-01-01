<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** What the site holds about one person, for them to take away. */
class MyData
{
    /** Where rows are theirs by their account number; those with an address too are found by it as well. */
    private const THEIRS = [
        'orders' => 'email', 'event_signups' => 'email', 'appointments' => 'email', 'comments' => 'email', 'blog_followers' => 'email',
        'product_reviews' => null, 'form_entries' => null, 'form_drafts' => null, 'enrollments' => null, 'applications' => null, 'certificates' => null,
        'submissions' => null, 'course_questions' => null, 'course_finishes' => null, 'lesson_progress' => null, 'lesson_notes' => null, 'video_watching' => null,
        'library_subscriptions' => null, 'payment_plans' => null, 'academy_registrations' => null, 'academy_grades' => null, 'academy_attendance' => null,
        'academy_scores' => null, 'dorm_assignments' => null, 'tuition_entries' => null, 'tuition_discounts' => null, 'money_received' => 'email', 'saved_carts' => null,
    ];

    /** Keys to things, and what is staff's own. */
    private const LEFT_OUT = ['token', 'password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes', 'paypal_order', 'capture', 'order_id', 'by_id', 'decided_by', 'marked_by'];

    /** @return array<string, mixed> */
    public function of(User $user): array
    {
        $clean = fn (object $row) => array_diff_key((array) $row, array_flip(self::LEFT_OUT));
        $data = ['account' => $clean((object) $user->getAttributes())];

        foreach (self::THEIRS as $table => $address) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            $rows = DB::table($table)->where(fn ($query) => $query->where('user_id', $user->id)->when($address, fn ($query) => $query->orWhere($address, $user->email)))->get();

            if ($rows->isNotEmpty()) {
                $data[$table] = $rows->map($clean)->all();
            }
        }

        if (isset($data['orders'])) {
            $data['order_items'] = DB::table('order_items')->whereIn('order_id', collect($data['orders'])->pluck('id'))->get()->map($clean)->all();
        }

        return $data;
    }
}
