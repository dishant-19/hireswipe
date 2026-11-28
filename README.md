# HireSwipe

A Tinder-style job app. Job seekers swipe on companies, companies swipe on job seekers, and when both like each other it's a match and they can chat.

Built with plain PHP and MySQL, so it runs on XAMPP, WAMP, MAMP or any normal PHP hosting.

## Set it up in 4 steps

1. **Copy the folder.** Put the whole `hireswipe` folder inside `htdocs` (XAMPP) or `www` (WAMP).
2. **Create the database.** Open phpMyAdmin, click **Import**, choose `database.sql`, and press **Go**.
   This creates the `hireswipe` database, all the tables, and some demo people.
3. **Check `config.php`.** If your MySQL password is not empty, type it in `DB_PASS`.
4. **Open the site.** Go to `http://localhost/hireswipe/`

Needs PHP 8.0 or newer.

## Try it quickly

All demo accounts use the password `password123`.

| Who | Email |
| --- | --- |
| Job seeker | `seeker1@demo.com` (Aarav, already matched with TechNova) |
| Job seeker | `seeker2@demo.com` (Diya: swipe right on GreenLeaf Foods to get an instant match) |
| Company | `employer1@demo.com` (TechNova) |
| Company | `employer2@demo.com` (GreenLeaf Foods) |

Tip: open two different browsers (or one normal and one private window), log in as a job seeker in one and a company in the other, and chat in real time.

## What's included

- Sign up with name, email, mobile, password and confirm password
- Log in with email and password, or with a mobile number and a one-time code (OTP)
- Forgot password and reset
- Choose your side after signing up: job seeker or employer
- Profile setup with full checks (job seeker: age, location, nationality, qualification, experience, expected salary, employment type, industries, picture, CV. Company: name, location, industry, position, employment type, salary, job details, logo)
- Swipe cards: drag, tap the buttons, or use the left/right arrow keys. Best-fitting profiles come first, with a "% fit" score
- Match pop-up when both sides like each other
- Matches list with unread counts, and a chat that updates by itself every few seconds
- Edit your profile any time

## New in this version

- **Light / dark mode**: toggle in the top bar; remembers your choice and follows the device the first time.
- **3D look**: pressable 3D buttons, layered cards, tilt on hover, a 3D swipe stack and a 3D landing scene. Phones get a bottom tab bar.
- **Validation**: live, per-field messages in the browser (names, email, mobile, password strength, numbers, files, pictures) plus the same checks again on the server.
- **Back button**: Back buttons on inner pages, the match pop-up closes with the browser Back, no private pages after logout, and a warning before leaving an edited profile.

## Important: OTP and password reset in demo mode

No SMS or email service is connected, so while `DEMO_MODE` is `true` in `config.php`, the OTP code and the password reset link are shown on the screen. Before you put the site online:

1. Set `DEMO_MODE` to `false`.
2. Add your SMS provider where `otp_login.php` says `TODO`, and your email sending where `forgot_password.php` says `TODO`.
3. Delete the demo accounts from the `users` table.

## Files

```
database.sql          the database (tables + demo data)
config.php            database login and settings
index.php             home page
register.php          sign up
login.php             log in (email + password)
otp_login.php         log in step 1 (mobile number)
verify_otp.php        log in step 2 (enter OTP)
forgot_password.php   ask for a reset link
reset_password.php    choose a new password
onboarding.php        choose job seeker or employer
profile.php           profile setup and editing
swipe.php             the swipe screen
matches.php           list of matches
chat.php              chat with a match
api/                  small helpers the swipe and chat screens talk to
includes/             shared page top, bottom and functions
assets/               styling (style.css) and scripts (app.js = theme, validation, back-stack)
uploads/              pictures, logos and CVs people upload
```

## 3D motion layer (v3d3)
- `assets/css/fx3d.css` + `assets/js/fx3d.js`: depth background on every page, smooth tilt/glare on all cards, magnetic buttons, 3D page enter/leave, hero orbit, theme-toggle flip.
- `assets/js/swipe.js`: velocity-based flick, stack that reacts to the drag, 3D stamps, deal-in, match burst.
- All of it switches off for "reduce motion"; pointer effects are skipped on touch screens.

## Matches, likes and uploads
- **Matches** page has three tabs: Matches, You liked, Liked you (with Like back / Pass).
- In a chat, the ⋯ menu has **Clear chat** (removes the messages for both people) and **Delete match** (removes the match and chat; your like becomes a pass).
- Uploads (profile picture, logo, CV) can be up to **20 MB**. Set in `config.php` (`MAX_UPLOAD_MB`), `.htaccess` and `.user.ini`. If your host ignores both, raise `upload_max_filesize` and `post_max_size` in `php.ini`. If files are kept in the database, MySQL `max_allowed_packet` should be at least 32M.

## Maps
- The exact pin (latitude/longitude) is now saved with the profile. Older databases get the two columns added automatically.
- Map picker: street / satellite switch, full screen button, scale, and an accuracy circle for "Use my current location" (desktop browsers often give only an approximate position, so drag the pin).
- Profile page shows the saved pin with "Open in OpenStreetMap / Google Maps" links. Swipe cards show "X km away" when both sides have a pin.
- Current location needs https (or localhost).

## Rapido-style map picker
The pin stays fixed in the centre; move the map under it. While you drag, the pin lifts. When you stop, the address and the saved latitude/longitude update. Floating 🎯 button jumps to your current location (blue dot + accuracy circle). Full screen mode adds the search bar on the map and a Confirm button. Zoom in to street level to set a pin.
