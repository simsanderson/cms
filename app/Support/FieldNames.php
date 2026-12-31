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
            'site_name' => __('site name'), 'site_url' => __('site address'), 'sites' => __('sites'), 'slug' => __('web address'),
            'starts_at' => __('start date'), 'style' => __('style'), 'thanks' => __('thank-you message'), 'title' => __('title'),
            'url' => __('address'), 'username' => __('username'), 'users' => __('people'), 'webhook' => __('service address'),
            'wording' => __('wording'),
            'about' => __('about'), 'abroad' => __('services to other countries'), 'ad_id' => __('ad'),
            'address' => __('address of the place'), 'advertiser' => __('advertiser'), 'all_day' => __('all day'),
            'answer' => __('answer'), 'answers' => __('answers'), 'approval' => __('approval'),
            'attempts' => __('times it may be taken'), 'audio_id' => __('sound file'), 'audio_url' => __('link to the sound file'),
            'bed' => __('bed'), 'beds' => __('beds'), 'blocks' => __('blocks'),
            'book' => __('book'), 'building' => __('building'), 'by' => __('how it is charged'),
            'byline_id' => __('byline'), 'capacity' => __('places'), 'category' => __('category'),
            'certificate' => __('certificate'), 'charge' => __('charge each term'), 'comment' => __('comment'),
            'copies' => __('copy addresses'), 'country' => __('country'), 'city' => __('city'),
            'region' => __('state or region'), 'postcode' => __('postal code'), 'line1' => __('street address'),
            'line2' => __('second address line'), 'phone' => __('phone'), 'countries' => __('country codes'),
            'course_id' => __('course'), 'courses' => __('courses'), 'credits' => __('credits'),
            'currency' => __('currency'), 'date' => __('date'), 'days' => __('days'),
            'description' => __('description'), 'digital' => __('nothing to send'), 'duplicates.compare' => __('fields to compare'),
            'duplicates.ignore' => __('words to ignore'), 'end_date' => __('end date'), 'end_time' => __('end time'),
            'ends' => __('end date'), 'ends_on' => __('end date'), 'extra' => __('added for each further item'),
            'fee' => __('fee each term'), 'file' => __('file'), 'file_id' => __('file'),
            'finals' => __('final grades'), 'first_yearly' => __('price for the first year'), 'for' => __('who it is for'),
            'form_id' => __('registration form'), 'free_over' => __('free for orders of at least'), 'free_shipping' => __('free shipping'),
            'from' => __('start date'), 'fromName' => __('sender name'), 'head' => __('loading code'),
            'heading' => __('heading'), 'height' => __('box height'), 'ignore' => __('words to ignore'),
            'in_order' => __('taken in order'), 'intro' => __('introduction'), 'kind' => __('type'),
            'language' => __('language'), 'length' => __('box length'), 'lesson' => __('lesson'),
            'lesson_id' => __('lesson'), 'library' => __('video library'), 'library_months' => __('months the library stays open'),
            'list' => __('list'), 'locale' => __('language'), 'markers' => __('who is told'),
            'marks' => __('attendance'), 'media' => __('picture'), 'media_mail' => __('books and media'),
            'messages' => __('messages'), 'method' => __('how it was paid'), 'minutes' => __('length in minutes'),
            'monthly' => __('price a month'), 'months' => __('months'), 'most_uses' => __('most uses'),
            'note' => __('note'), 'notify_emails' => __('email addresses'), 'online_url' => __('link to join online'),
            'opens_after_days' => __('days before the lessons open'), 'options' => __('choices'), 'organization' => __('name of your organization'),
            'usps.origin' => __('ZIP code you send from'), 'usps.packing' => __('weight of packing'), 'party' => __('most one person can sign up'),
            'parts' => __('set payments'), 'pass' => __('percent needed to pass'), 'pass_fail' => __('pass or fail'),
            'pass_mark' => __('pass mark'), 'passage' => __('passage'), 'passage_on' => __('Bible passage'),
            'path' => __('web address'), 'payment_amount' => __('each payment'), 'payments' => __('monthly payments'),
            'pdf' => __('PDF'), 'pdf_id' => __('PDF'), 'percent' => __('percent'),
            'picture' => __('picture'), 'pictures' => __('pictures'), 'place' => __('place'),
            'post_ids' => __('posts'), 'preached_on' => __('date'), 'price' => __('price'),
            'products' => __('products'), 'programs' => __('programs'), 'published' => __('published'),
            'published_at' => __('publish date'), 'quantity' => __('quantity'), 'question' => __('question'),
            'rate' => __('rate'), 'reason' => __('reason'), 'registration_closes' => __('registration closes'),
            'registration_opens' => __('registration opens'), 'remind' => __('days between reminders'), 'repeat_until' => __('repeats until'),
            'repeats' => __('repeats'), 'requires_course_id' => __('course required first'), 'requires_id' => __('program required first'),
            'right' => __('right answer'), 'room' => __('room'), 'scale' => __('letter grades'),
            'score' => __('score'), 'scores' => __('scores'), 'seats' => __('seats'),
            'section' => __('section'), 'section_id' => __('section'), 'send_at' => __('send date'),
            'series' => __('series'), 'service' => __('service'), 'services' => __('services'),
            'sex' => __('man or woman'), 'ship_class' => __('shipping class'), 'shipping' => __('shipping'),
            'show_to_all' => __('everyone may see it'), 'signer' => __('who signs it'), 'signer_title' => __('their title'),
            'skip' => __('may skip the required program'), 'sku' => __('item number (SKU)'), 'speaker' => __('speaker'),
            'starter' => __('starter site'), 'start_date' => __('start date'), 'start_time' => __('start time'),
            'starts_on' => __('start date'), 'state' => __('state'), 'statement' => __('words between the name and the course'),
            'stock' => __('in stock'), 'student' => __('student'), 'subject' => __('subject'),
            'tax_name' => __('name of the tax'), 'tax_rates' => __('sales tax rates'), 'taxable' => __('taxable'),
            'teachers' => __('teachers'), 'term_id' => __('term'), 'text' => __('text'),
            'theme' => __('theme'), 'timezone' => __('time zone'), 'token' => __('token'),
            'topic' => __('topic'), 'tracking' => __('tracking number'), 'translations' => __('translations'),
            'tuition' => __('tuition'), 'type' => __('type'), 'until' => __('end date'),
            'user' => __('person'), 'user_id' => __('person'), 'variants' => __('options'),
            'video_id' => __('video file'), 'video_url' => __('YouTube or Vimeo link'), 'was_price' => __('earlier price'),
            'weight' => __('weight'), 'weights' => __('weights'), 'width' => __('box width'),
            'words' => __('words'), 'written_on' => __('date'), 'yearly' => __('price a year'),
        ];
    }
}
