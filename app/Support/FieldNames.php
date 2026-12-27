<?php

namespace App\Support;

use Illuminate\Validation\Validator;

/** What a field is called inside a message such as "The … field is required", in the reader's language. */
class FieldNames extends Validator
{
    protected function getAttributeFromTranslations($name)
    {
        $parts = array_values(array_filter(explode('.', $name), fn (string $part) => ! is_numeric($part) && $part !== '*'));
        $names = self::names();

        return $names[implode('.', $parts)] ?? $names[end($parts) ?: ''] ?? $names[$parts[0] ?? ''] ?? parent::getAttributeFromTranslations($name);
    }

    /** @return array<string, string> field => name */
    public static function names(): array
    {
        return [
            'active' => __('active'), 'all_sites' => __('every connected site'), 'also' => __('also tell'), 'alt' => __('description'),
            'amount' => __('amount'), 'audience' => __('who sees it'), 'body' => __('text'), 'button' => __('button'),
            'circles' => __('circles'), 'client_id' => __('client ID'), 'code' => __('code'), 'color' => __('colour'),
            'current_password' => __('current password'), 'db_host' => __('database server'), 'db_name' => __('database name'),
            'db_password' => __('database password'), 'db_port' => __('database port'), 'db_user' => __('database user'),
            'email' => __('email'), 'emails' => __('email addresses'), 'en' => __('English wording'), 'english' => __('English wording'),
            'ends_at' => __('end date'), 'excerpt' => __('summary'), 'fields' => __('questions'), 'files' => __('files'),
            'from_address' => __('from address'), 'from_name' => __('from name'), 'host' => __('server'), 'image' => __('picture'),
            'image_id' => __('picture'), 'is_home' => __('home page'), 'items' => __('menu links'), 'label' => __('label'),
            'link_label' => __('link wording'), 'link_url' => __('link address'), 'mail_from' => __('from address'),
            'mail_host' => __('mail server'), 'mail_password' => __('mail password'), 'mail_port' => __('mail port'),
            'mail_username' => __('mail username'), 'member_level_id' => __('member level'), 'message' => __('message'),
            'mode' => __('mode'), 'model' => __('model'), 'name' => __('name'), 'new_tab' => __('open in a new tab'),
            'notify' => __('who is told'), 'number' => __('member number'), 'numbers.pattern' => __('number pattern'),
            'numbers.start' => __('starting number'), 'numbers.when' => __('when numbers are given'), 'password' => __('password'),
            'payment' => __('payment'), 'payment.amount' => __('amount'), 'payment.currency' => __('currency'),
            'payment.description' => __('payment description'), 'payment.type' => __('payment kind'), 'port' => __('port'),
            'questions' => __('questions'), 'rank' => __('rank'), 'registration' => __('sign-up setting'),
            'reply.field' => __('reply address question'), 'reply.message' => __('reply message'), 'reply.subject' => __('reply subject'),
            'role' => __('role'), 'routes' => __('rules'), 'routes.field' => __('question'), 'routes.match' => __('comparison'),
            'routes.value' => __('answer'), 'routes.user' => __('person'), 'routes.email' => __('email'), 'secret' => __('secret'),
            'site_name' => __('site name'), 'site_url' => __('site address'), 'sites' => __('sites'), 'slug' => __('address'),
            'starts_at' => __('start date'), 'style' => __('style'), 'thanks' => __('thank-you message'), 'title' => __('title'),
            'url' => __('address'), 'username' => __('username'), 'users' => __('people'), 'webhook' => __('service address'),
            'wording' => __('wording'),
        ];
    }
}
