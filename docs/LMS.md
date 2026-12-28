# Courses, programs and the video library

Owner, 2026-12-27. The first use is a counseling school, but any site can set up its own.

## What it has to do
- **Programs** (for example a 30 hour certificate, a master's and a doctorate): each holds courses; a course holds lessons, assignments and tests. Bought once, in full or in payments over a set period.
- **Video library:** videos only, with no assignments or tests. Paid monthly or yearly.
- Master's and doctorate students watch the library at no extra cost; certificate students do not. It must be a setting, because things added later may or may not include it (owner, 2026-12-27).
- People have confused the library with the courses, because both were styled and sorted the same way.

## Proposed design
- The library is its own part of the site, not a kind of course: its own menu link and layout, sorted by topic and speaker with search, a Watch button, and no enrolling, progress or certificate.
- A lesson can be any of these, alone or together: written text, documents and other resources, audio, video (uploaded, or a YouTube or Vimeo link). So a lesson may be only documents, only text, or text with audio or video (owner, 2026-12-28).
- A video is stored once and can appear in a lesson and in the library.
- A course can belong to more than one program.
- Each thing sold says what it opens. A program opens its courses. Each program, and anything else sold later, has its own "includes the video library" switch, off until turned on. With it on, you also choose how long the library stays open after the student finishes: a set time, no time at all, or for good (owner, 2026-12-27). A library subscription opens only the library.
- A subscriber who buys a program that includes the library stops being charged for the subscription.
- Payments over time and subscriptions both use PayPal's recurring billing: a set number of charges, or charges until cancelled.
- A missed payment on a program locks nothing by itself. Staff and the student are told by email and push, and staff decide what to do (owner, 2026-12-27).
- Each program can require another to be finished first. Staff can let a particular student skip that (owner, 2026-12-27).
- Assignments are read and marked by staff; tests can mark themselves where the answers are fixed.

## Built

- Video library (item 115): videos are kept apart from courses, with their own page at `/library`. Open to staff,
  subscribers (monthly or yearly), and anyone holding something that includes it: a course or program while studying and
  for the set months after finishing, a member level while held and after, a product after buying. An enrollment called
  off takes what it included with it. Buying a course, program or level that includes it, or a product that includes it
  for good, stops the subscription charges.
- Courses and lessons (item 103): Learning, Courses in the admin. A course has a picture, a description, who may take it and
  its lessons in order. `/courses` lists what the visitor may take; a lesson page has the player, the written text, the
  documents, previous and next, and the list of lessons. Uploaded files are handed out only through the course.
  My account lists the courses a person has opened, each with the lesson they were on.
- Until enrollment (item 106), "who can take it" is the only gate: it follows the same choices as pages and products.
- Programs (item 104): Learning, Programs in the admin, and `/programs` on the site. A course can be in several. A program
  may require another first; its courses stay shut until the student has finished that one or staff let them skip it,
  unless another open program holds the same course. Staff add a student by the email of their account and mark
  "may skip" by hand, and can mark "finished" by hand too.
- Assignments and tests (item 105): added to a course, optionally after a lesson. An assignment takes writing, a file or
  both, and staff mark it under Learning, Marking. A test marks itself (one choice, several, or a short answer) unless it
  has a written answer, which staff read; it has a pass mark and may limit the tries. Students are not shown which answer
  was right. Staff named on the course (or everyone who can mark, including Instructors) are told of work to mark, and the
  student is told the result, by email and push. Files handed in are kept out of the public folder. Question wording is
  translated on the Translations screen.
- Enrollment (item 106): a course or program may have a price (0 is free) and a number of months it stays open. People
  enroll on its own page, not in the shop; a price makes an order paid with PayPal, and payment lets them in. A held
  payment lets nobody in; a cancelled or fully refunded order ends the enrollment. An enrollment in a program opens its
  courses. Staff see them under Learning, Enrollments, and can enroll someone without payment or end one. No tax is
  charged on enrollments. A discount code is typed on the order before paying, and may be limited to chosen courses
  or programs; one that names nothing is good on everything. A course with no price works as before.
- Progress (item 107): a student marks each lesson finished. A course is complete when every lesson is finished and every
  assignment and test passed, and a program finishes itself when all its courses are complete. All of it belongs to the
  person, not the enrollment, so it is still there when they enroll again; a test not yet passed gets its tries afresh.
- Approval (item 108): a course or program with a price (or 0) may require approval. A signed-in person applies on its
  page, editors are told, and Learning, Applications approves or declines. Approving a priced one makes their order and
  sends the link by email and push; paying enrolls them. A free one enrolls them at once. Approval stands, so enrolling
  again later needs only payment, until staff decline it.
- Lesson order and video (item 109): a course is either in any order or in order, where a lesson (and the work after it)
  opens only when the lessons before it are finished. A video, uploaded or on YouTube or Vimeo, cannot be skipped forward
  until it has been watched once, going back is free, it resumes where they left off, and the lesson can be finished only
  once it has played to the end. Audio is not held. Staff who edit courses are not held. The player enforces this in the
  browser, so it stops ordinary skipping, not someone who goes around it with browser tools.
- Set payments (item 111): a program with a price can also be paid in a set number of monthly payments of a set amount.
  The order page offers both. PayPal charges them as a subscription; the first lets the student in. The site asks PayPal
  what has arrived when visits come in, so no scheduled task or webhook is needed. A missed payment tells staff and the
  student once, by email and push, and locks nothing; staff decide, under Learning, Payment plans and Enrollments. Ending
  the enrollment or cancelling the order stops the charges. A discount code lowers each payment alike. After three failed
  charges in a row PayPal pauses the subscription. Refunds of single payments are made in PayPal and not tracked here.
- Certificates (item 112): each course and program has a "Gives a certificate" switch. A student gets one on completing
  it (by the same rules as progress, or staff marking a program finished), and is told by email and push. It has its own
  address, which anyone given it can use to see it is real, and prints or saves as PDF from the browser. It keeps the name
  and title it was given under. Settings, Certificates sets the wording, signer, logo and signature. Staff see them under
  Learning, Certificates, and can correct a name, withdraw, restore or give one by hand. Turning it on later gives them
  to those already finished, without writing to them.
