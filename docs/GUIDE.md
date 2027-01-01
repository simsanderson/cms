# Using the site

What is built today. What is still to come: [ROADMAP.md](ROADMAP.md). Installing and updating: [DEPLOY.md](DEPLOY.md).

Sign in at `/admin`. Do **Settings, Mail** first (owner): sign-up, password reset and notices all need email.
Turn on two-step sign-in from your profile; connected sites stay hidden until you do.

If you maintain the project itself, save a GitHub token under Settings, Languages; Translations then offers **Send fixes to
GitHub**, which opens a pull request with the wording you pick. GitHub must say the token can write to the repository. Such a token can also change the code every site
installs, so keep it only on a site nobody else controls, and use **Remove token** before handing a site over.

If you lose your phone and backup codes, another owner can turn two-step off under Users. If you are the only owner, use your
host's file manager to make `storage/app/two-step-off.txt` containing just your email address, then sign in with your password.

## Content

- **Pages** and **Posts:** write, keep as a draft or publish. Posts show at `/blog`.
- **Media:** upload once, use anywhere.
- **Menus:** header, header buttons and footer. Drag to order. Each link can show to everyone, visitors, signed-in people, or a member level and higher (a person’s own level or their group’s).
  Sign in / out and Create account are ready-made links.
- **Announcements:** a strip above the header or a pop-up, with a start and an optional end.

## Blocks and the page builder

A page or post can be written in one box, or made of blocks: banner, columns, cards, team, questions, form, latest posts and others.

- On the edit screen, **Use blocks instead** turns what you wrote into a text block. Add, move, copy and remove blocks there. Each language's words are typed in under its own button.
- **Open the page builder** shows the whole screen: drag blocks from the left onto the page, click any words on the page to type over them, and use the panel on the right for pictures, links and lists. Formatted text shows its own small toolbar.
- The phone, tablet and computer buttons show each size. **Spacing and style** then applies to the size you are looking at; a smaller one follows the larger until you change it. Choose *Hidden* to leave a block off that size.
- **Layouts** adds a ready-made page or something you kept earlier. **Keep this block** and **Keep this page** save it for another time.
- On a published page, **Save draft** keeps your work without showing it; **View** shows the draft and **Publish** puts it live. **Discard draft** throws it away.
- **History** on the edit screen shows how the page read after each save, and can bring one back.

## Search

The magnifying glass at the top of the site searches pages and posts in the language being read. Drafts never show, and what is kept for members shows only to those who may read it.

## Colours, fonts and sizes

**Settings, Appearance** (the owner) picks a style, and under **Your own changes** sets any colour, font, size, width or corner over it. A warning shows when words would be hard to read. One page or post can differ again under **Design of this page** on its edit screen. What is left empty follows the level above, and updates never overwrite your changes.

**Trying changes first.** Appearance and each template have **Save draft** and **Publish**. A draft is not public; **Preview** shows you the whole site with your drafts on, until you press **Stop previewing**. **History** lists what was published before, to look at or bring back. A single page's design is saved with the page, and its history is the page's own.

## Templates

**Settings, Templates** (owners and admins) lays out each kind of page: home, pages, posts, the blog, search, form pages and the not-found page. Change one and every page of that kind follows. **Reset** goes back to the built-in layout.

**Header** and **Footer** are built the same way. **Layouts** in the builder offers ready-made ones. The main menu block can show submenus as a list or as a wide two-column panel, and the header can be kept at the top while scrolling. On phones the menu folds behind a button.

## Forms

Make one under **Forms**, then put `[form:its-address]` on a page or link to `/form/its-address`.

- Choose who is told: people with accounts, and other email addresses.
- Rules can tell a particular person or address when an answer matches.
- The sender can get a reply; each entry can be sent on to another service.
- A question can ask for a file (a document or picture, up to 50 MB, or less if the server takes less), on forms and at sign-up. It is kept away
  from the public site; staff download it from the entry, or under **Users**. It goes when the entry or account does.
- A form can take a PayPal payment (keys go in **Settings, Payments**).
- Entries are kept, and download as a spreadsheet file.

## Accounts and member numbers

**Settings, Accounts** chooses who can sign up: only people you add, anyone who confirms their email,
or anyone once you approve them (**Users, Approve**). There you also choose who hears that someone is waiting,
and what to ask at sign-up.

Member numbers are a pattern you write:

| Part | Gives |
|---|---|
| `{number:3}` | the count, at least three digits |
| `{year}` | this year |
| `{Question}` | the answer to the question with that name; `{Question:2}` its first two characters |
| `[ ... ]` | left out when an answer inside is empty |
| `[ ... \|Question=A,B]` | shown only for those answers |

A choice written as `Texas (TX)` uses `TX`. With `{Country}-[{State}|Country=US,CA]{number:3}`:
`US-TX001` in Texas, `BR-001` in Brazil. Whatever comes before the number counts on its own,
and a number is never given twice. Members can sign in with it.

For someone you add yourself, use **Users, Give number**.

## Adding a form sender to a group

In a form, choose a group under **Add the sender to a group**. Each entry then has a button to approve the
sender. Someone with an account is added; anyone else is emailed a link (good for seven days) to make one with
their own password. Nothing happens to anyone you do not approve.

## Approving sign-ups

Under **Users**, someone waiting can be approved or declined. Declining emails them (with your reason, if you give
one) and removes the account. A warning appears when the name, mailbox or telephone number matches another account.
What sign-ups are told can be worded under **Settings**, on the accounts tab.

## Keeping things to members

Pages and posts have **Who can read it**, and files under **Media** have **Who can open it**: everyone, anyone
signed in, or a member level and higher. Visitors are asked to sign in. A file kept to members is moved out of the
public folder and gets a new address; links in pages, posts, menus and announcements follow it. A copy a browser or
cache took while it was public may stay there for a while.

## Your language and notices

Under **Sign-in and security**, each person picks their language and, for form entries and new accounts, whether they are told
by email, on their devices, both or not at all. Messages that protect an account are always sent.

## Outside AI apps (MCP)

On your **Sign-in and security** screen, under **AI apps**, make a key (it asks for your password and shows the key once). Give an AI app
the address shown there, `https://your-site/api/mcp`, with the header `Authorization: Bearer` and the key. In Claude
Code the command is shown with the key. The key does only what your account may do: content staff work on content;
writers on their own blog; the owner with two-step sign-in also on settings, the look and `custom/` code, where code
still waits for a yes on the Companion screen. Changes are listed under AI changes. Changing your password deletes
your keys.

## A test site

While a site is being moved here or tried out, the owner switches on **Settings, Test site, This is a test
site**. Search engines are told to leave it alone, email and notifications reach staff accounts only (members get
nothing, password links included), and newsletters are not sent. Switch it off when the site opens.

## Moving from WordPress

First switch on the copy setting above. Then, on the server, from the site's folder:

```
php artisan cms:import-wordpress https://old-site --user=name
```

It asks for an application password (WordPress, Users, your profile) and keeps it nowhere. It brings the media
library, published pages and the header and footer menus, and only reads the old site. A page visitors could not
read there is for members here, and so are the documents linked only from such pages. Running it again adds what is
new and leaves what is here; `--again` writes over the pages, and `--page=about-us` (as often as needed) keeps to
those pages. A page made with the Elementor builder comes as blocks you can click and change: its rows, columns,
cards, quotes, videos, recordings and buttons. Forms are made again by hand.

A WooCommerce shop and The Events Calendar come too, with `--only=media,products,orders,events` and `--user`.
Products keep their choices, categories and who may see them; past orders keep their numbers and no one is sent a
message about them. Files that are sold are locked on the old site, so upload each one here and give it to its
product or choice; the command lists them. Discount codes and shipping prices are set up again by hand.

A registration form: make it under **Forms**, then choose it on the event. Questions can sit side by side
(**Half** or **A third**), and a **Heading** divides a long form into parts. A **Number** question can carry a price
for each, the payment can add those up, and **Also offer paying later** covers paying at the door.

Members come with `--only=members`, and `--number-field=` naming the old account field that holds their number.
Set up the sign-up questions and number pattern first, so their answers land in your questions. Old passwords
cannot be read: each person chooses a new one with **Forgot password**, by email address or number. Without `--user` only what anyone can see comes, and no
menus. Kinds of file this site does not take are listed at the end.

## How your site looks
The owner picks a style under Settings, Appearance: Plain, Ocean, Forest, Plum or Parchment. Each shows how it looks light and dark. The choice changes the public pages, your emails and the colour of the installed app. Buttons and announcements keep the colour you gave them, and the admin keeps its own look.

## Your app icon

Under **Settings, App icon**, the owner picks a picture from the library (square, at least 512 pixels).
It is used for the installed app, the browser tab and notifications. A picture with a see-through
background also gives the small mark in an Android phone's status bar; a solid one keeps the built-in mark.

## Pictures made by AI

**Make with AI** on the App icon tab, or **Make a picture** in Media (owner only), asks for a description and shows
choices; the one you keep goes into Media. It uses your OpenRouter key (Settings, Languages), and OpenRouter charges
for each picture. Choices you do not keep are thrown away after a day.

## Languages

Add languages under **Settings, Languages**. **Translations** holds every word the site shows.
With a translation service key, **Translate what is missing** there does that wording and then pages, posts,
products, courses and lessons, a batch at a press; wording already written is left alone.

Write your content in English; other languages are added on top of it.

- **Pages and posts:** the editor has a tab for each language. Fill in the title, summary and body, or press
  **Translate from the original** (needs a translation service key). What you leave empty shows as written in English,
  and the tab tells you when the English has changed since.
- **Menu links, header buttons, announcements, forms and sign-up questions:** they appear under **Translations**
  (choose **Your own wording**) once saved. Answers people send are kept as you wrote the question and its choices.

## Sending and sales tax

- Settings, Store: your own ways of sending, and USPS prices once its keys are saved, for the United States and
  for other countries.
- Sales tax: write rates by country, state and postal code, or choose a state under "Sales tax for any address".
  Its own rate files are fetched free from the Streamlined Sales Tax agreement and fetched again each quarter.
  With USPS keys the address gives the exact city and county rate; without them the lowest rate in the ZIP code
  is charged. `php artisan cms:tax-files OK` does the same from the command line.

## Memberships

Under **People, Member Levels**, give a level a **price to join** to let people buy it, or 0 to let anyone signed in
join free. Leave the price empty for levels only staff give. **How many months** sets how long it lasts; empty is for
good. Then keep a page, post, course, product or file to that level and higher. Someone without it who opens the page
sees its title and a button to join, and `/membership` lists every level on offer (add it to a menu). Members renew
there or from My account, and early renewal adds on to the time left. Money is taken once each time, not charged again
by itself. Staff can also give or end a membership under **Enrollments**.

## Sermons

**Content, Sermons.** Give each a title and the date it was preached, and as much as you like of: speaker, passage,
series, service, a summary and notes. Add the message as sound (an MP3 up to 20 MB, or a link to one kept elsewhere),
video (a YouTube or Vimeo link, or a small file) or a PDF, which is shown on the page with a link to download it.
Visitors find them at `/sermons` (add it to a menu) and can search or filter by speaker, series, service, Bible book
and year. The book comes from the passage, so start it with the book's name. The page builder has a **Latest sermons**
section. Sermons are open to everyone.

**Not a church?** Under **Settings, Sermons** call the section whatever you like (Episodes, Talks), give it its own web
address, rename the speaker, passage, series and service fields, and switch off the passage (with its Bible book filter)
or the service. Old `/sermons` links go on to the new address. The menu, headings and settings tab follow the new name.

## Blogs and prayer letters

**Content, Blogs.** Make one for each writer: a name, a picture, a few words about them and its own address. Choose the
**writer**; give a new person the **Writer** role under Users, which lets them into the admin to write on their own blog
and nothing else. Editors can write on any. Make two-step sign-in part of a writer's setup if their letters matter.

Each letter or post has a title and a date, with words typed on the page, a PDF, or both. A PDF is drawn on the page so
it can be read on a phone, with a link to download it. Visitors find the blogs at `/blogs` (add it, or one blog, to a
menu).

People can **follow** a blog by email. A visitor first confirms by the link sent to them; someone signed in presses
once. When a letter is first published its followers are emailed, a few at a time as people visit the site, and every
email to a visitor has a link to stop. Turn **Email followers** off to publish quietly. Everything on a blog is public.

## Events

**Content, Events.** Give an event a title, when it starts, its time zone and, if it has them, a place, an address (a
map link is made from it) and a link to join online. It can repeat every week, every two weeks or every month, with
single dates left out. Visitors find events at `/events` (add it to a menu), and the page builder has an **Upcoming
events** section.

Turn on **People can sign up** to take names for each date, with a limit on places if you like. Each person gets a
confirmation with a link to cancel, and a reminder the day before. Choose which staff are told. Changing a date's time,
leaving a date out or deleting a published event tells those signed up. Reminders go out when someone visits the site.

## Video library

**Learning, Video library** holds the videos: each video has a title, a topic, a speaker, and a YouTube or Vimeo link or an
uploaded file. Visitors find them at `/library` (add it to a menu) by topic, speaker and search.
Everyone sees what it holds; only those with the library can open a video.
The library keeps where each person stopped and marks what they have watched; they can mark a video by hand too.

Under **Settings, Video library** set the price a month and a year; PayPal keys are needed. A subscription is charged
until the person stops it from My account, or staff stop it under **Learning, Library subscriptions**.

A course, program, member level or product can include the library: tick **Includes the video library** on it and say
how many months it stays open afterwards (empty means for good, 0 closes it). Someone who buys one that includes it is
no longer charged for a subscription.

## Connected sites

On one site get a one-time code; on the other enter that site's address and the code. Sites can be grouped into circles.

**Sign in once.** To let people from another site open this one without a password, go to Connected Sites, Edit that site and
tick the box. They need an account here with the same email. Then use Open, or the Sites menu, on the other site. The first
time, this site asks for their password, to prove both accounts are theirs; after that they go straight in.

**Share pages, posts and accounts.** In the same Edit box, tick what that site may do here: send pages and posts, or see and add
accounts. Then on the other site use **Send to sites** on a page or post, **Add to sites** on a user, or **Users** beside this
site under Connected Sites.

**Courses and programs.** With the pages-and-posts box ticked, use **Send to sites** on a course or program. A new copy
arrives as a draft with its lessons, assignments, tests and files. Set its price there if that site uses other money, then
publish it. Sending again updates the words, lessons and files and leaves the price, the address and students' progress.

**Orders.** To let another site see the orders here, tick that box. Then on the other site use **Orders** beside this site,
or Store, Orders, **All sites** for the newest from every site together. To act on one, open the site it is on.

## Themes, course categories and lesson lengths

Settings, Appearance: choose a theme (Plain, Church, Recovery ministry, Nonprofit, Store, School and courses) and then a
style. Each theme also adds ready-made pages to the page builder. Courses can be given a category, which the course list
and search go by, and a lesson can say how many minutes it takes.

A starter site, chosen in the setup wizard or under Settings, Appearance, adds a theme with its pages, menus, a contact
form and a few entries marked "Sample". On a site that already has content it only changes the theme and adds drafts. A
donate button is added where payments are already set up.

Members have a profile too, linked from My account: name, email, password, two-step sign-in, language and which notices
they get.

Under Settings, Appearance, the look (theme, colours, fonts, headers, footers and page layouts, with their pictures) can be
downloaded as a file, loaded from one, or sent to connected sites and circles. It arrives as drafts: preview, then publish.
The receiving site has to allow the sender to send pages and posts.

For a newspaper or magazine: make Sections and Bylines, give each post one of each, and set "Publish on" to hold a post
until a time. Each section and writer has a page, the "News front page" block lays out the home page, and feed readers
use /feed.

Ads: add the "Ad" block wherever one should show, in a page or a template. Ads you sell (Ads in the menu) have a picture,
a link and dates, and count views and clicks. For an ad network, paste its code under Settings, Ads.

Newsletter: under Settings, Newsletter, save the key and secret of an application you make in your own Constant Contact
account, sign in, and pick the list and sending address. Put the "Newsletter sign-up" block on a page (or link to
/newsletter); a reader is added only after following the link emailed to them. Under Newsletters, pick posts, preview,
and press Send. Constant Contact sends it and handles people leaving.

AI changes (menu, owner only) lists everything an AI changed, what it was before and after, and undoes it. Anything
edited since is left alone unless you choose "Undo the rest".

Companion (the round button on every page, or the menu; owner only, with two-step sign-in): ask for changes in your own words. It needs the OpenRouter key
from Settings, Languages. It works on content, layout, translations and a few settings; those are listed under AI changes.
It can look up people and orders, and asks for your yes before approving, enrolling, sending, cancelling or
publishing anything. It never touches roles, payments, passwords or keys. Code it writes goes in the site's own `custom/` folder, which updates never
touch, and waits for your yes; if it fails it is turned off and you are told. Back up `custom/` with the site.

The companion can work across a circle: pick it under "Works on". Each other site must first allow it (on that site:
Connected Sites, Edit, "That site's companion may read and change..."), and lists and undoes the changes itself.

## Moving courses from Tutor LMS

Make the export under Tutor's **Tools, Import/Export**, with user data kept. Write a plan file naming the old site,
the course categories that make up each program, the old membership levels and the accounts, mark the new site as
a test site, then run `php artisan cms:import-tutor export.zip plan.json`. Video-only courses arrive in
the video library. Lesson-by-lesson progress is not in Tutor's export: finished courses come over as finished.
Delete the export and the plan file afterwards, as both name people.

## Course questions

A signed-in student can ask a question under a lesson, or on the course page. Only that student and staff see it. Staff
answer under Learning, Questions; each side is told of the other by email and push, unless they turned that off.
`cms:import-wordpress --only=questions --user=NAME` brings old Tutor LMS questions over.


## Certificates

Tick **Gives a certificate** on a course or program. Each certificate has its own number and address. From that
page it prints on letter paper, or as a business-card-size wallet card, either on a letter page to cut out or
straight to a card printer. The code on the card opens the page that shows the certificate is real.

## History

Pages, posts, courses, lessons, products and events keep their last 30 saves. **History** on the edit screen
(**What changed** for pages and posts) shows what each save took out and put in, and **Bring back** returns the words.

## The last copy before switching

On the day of the switch, one run brings what is new since the first copy. It adds members, orders, products,
pages, events, courses, lessons, progress, handed-in work, past form entries and watched marks, and doubles nothing.
Words edited here are never written over: what changed on the old site is listed for you to look at. Menus are
not brought again. A product's stock is taken from the old shop, which was still selling.

Take fresh exports from the old site into one folder, with a `final.json` naming them (see
`app/Services/FinalCopy.php` for what goes in it), and, while the site is still marked as a test site, run:

    php artisan cms:final-copy /path/to/folder

Back up this site first. Running it again is safe.

## Academy

Settings, Academy turns it on. Under Academy, add a term, then classes in it (a course, its teachers, days, seats). Students
register at `/academy` (add it to a menu) and see their classes on My account. A full class has a waiting list. A teacher
sees their own classes and takes attendance.

Teachers open a class and press Lessons and tests to write what that course teaches, while the term runs. The course is
shared, so a change shows to everyone taking it. The price and who sees it stay with those who run courses.

Staff roles, chosen under Users (Other jobs adds more than one):

- Principal: courses and programs, applications, enrollments, classes, terms, grading, certificates, forms and announcements.
- Secretary: applications, enrollments, classes and their lists, terms, transcripts, certificates, forms and announcements.
- Teacher: their own classes (attendance, grades, lessons, tests), and the grading and questions of the students in them,
  or of a course that names them to grade it.
- Bursar: orders, payment plans and library subscriptions.
- Store manager: products, orders and discount codes.
- Dorm supervisor: dorm rooms and who is in them.

Tuition: set how it is charged under Settings, Academy (by credit or by term, a fee each term, rates for particular
programs, set payments, reminders, a hold). Registering for a class then charges the student's account. Students pay
under My tuition; money handed in, scholarships and other charges (a room, say) are added under Academy, Tuition. A
charge made before the term starts goes again if the student drops; afterwards, add a credit. A refund of part of an
online payment is not seen by the account: add a charge for it. 
Discounts: give one to a student under Academy, Tuition (a percent or an amount, for one term or every term); it follows
their classes as they add and drop. Or tick Good on tuition on a discount code: a student types it under My tuition and it
comes off that term's tuition, once. Discounts come off tuition, not fees or other charges.

Dorms: add rooms under Academy, Dorms (building, room, beds, men or women, a charge each term). Open a room to give a
student a bed for a term; giving one in another room moves them. The student is told, sees it in My account, and the
charge goes on their account. A dorm supervisor (a job under Users) does this work.

Grades: open a class and press Grades. Add the course's assignments and tests, and any mark of your own (participation,
a paper exam), each with a weight. What students handed in fills itself in; type over a score to change it. Release
final grades puts them on transcripts and tells the students; take them back to correct one. Students see their scores
and grades at `/academy/grades` and print a transcript there. Settings, Academy sets the letter scale and the pass mark.

## Appointments

**Appointments** → **What can be booked**: add each kind with its length and the hours it is open each day. Visitors book at `/book`. Those booking are sent a confirmation with a link to cancel, and a reminder the day before.

## Repeating payments, gift cards and reviews

A form with a payment can take it every month or every year (**How often**). A person stops it in PayPal or under My account; staff can stop it from the form's entries.

A product of the kind **A gift card** sends a code once paid; its choices are the amounts. The code is typed on the order when paying. **Store** → **Gift cards** shows what is left on each.

Buyers can review what they bought. Reviews show once approved under **Store** → **Reviews**.

## Comments, directory and podcast

**Settings** → **Community** turns on comments under posts (each is approved before it shows) and the member directory at `/member-directory`, where only those who choose are listed. Under My account each person can download what the site holds about them and ask to be removed.

The sermons (or episodes) section is also a podcast: give podcast apps its address followed by `/feed`.

## Everyday shortcuts

The dashboard lists what is waiting; comments, reviews, new accounts and applications can be approved right there. **Users** → **Open** shows one person's orders, courses, forms, appointments and event sign-ups together.

On the public site, the staff bar's **See as** shows it as a visitor, a member or a member level does. **Back to myself** returns.

Anyone can sign in without their password: the sign-in page emails a link that works once, for 15 minutes. Two-step sign-in is still asked for.

## Money, donations, check-in and the cart

**Money** (top of the menu) shows what came in each month and from where, with refunds taken off and test payments left out. **Download** gives the bookkeeper every line.

A donation is a form with **the payer chooses the amount**, once or repeating; the Donations block shows it. Each person prints their year under My account, and staff from their page under Users.

At an event, open **Sign-ups** on a phone and press **Check in**.

Under **Settings** → **Store**, turn on the one-time cart reminder and choose when staff are warned that stock is low.
