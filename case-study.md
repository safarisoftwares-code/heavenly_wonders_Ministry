# How Heavenly Wonders Ministry reduced email delivery from 60 seconds to 2 seconds with FormBridge

*A real-world technical case study on browser-side optimization*

## Introduction

When Heavenly Wonders Ministry launched their prayer request form with FormBridge, everything worked — except for one critical flow: password resets. Reset emails were taking 60+ seconds to arrive, sometimes failing entirely. The admin was experiencing 60+ second delays and had to give up before the email landed in their inbox.

This is the story of how they diagnosed the problem, found an unexpected bottleneck, and shipped a fix that made password resets **30x faster**. It's also a story about why FormBridge is architected differently from traditional form backends — and why that architecture makes this kind of optimization possible.

## The Setup

Heavenly Wonders Ministry is a **Kenyan ministry** dedicated to teaching Scripture, equipping believers, and helping people walk in everyday victory through the Word of God. They run [heavenlywonders.co.ke](https://heavenlywonders.co.ke) with a small prayer request form powered by FormBridge.

Their original integration was straightforward: a PHP script on their shared hosting server handled everything.

Admin clicks "Forgot Password" -> PHP generates a 6-digit code -> PHP solves the FormBridge PoW challenge -> PHP sends email via FormBridge API -> Admin receives reset code.

But the admin was experiencing 60+ second delays. Not acceptable for password resets.

## The Investigation

The team at Heavenly Wonders reached out to FormBridge founder John Mutiso. Initial assumption: Resend (FormBridge's email provider) was the bottleneck.

But after running timing tests from a clean environment, the numbers told a different story:

| Step | Time |
|---|---|
| FormBridge API response | 2.2 seconds |
| Email delivered to Gmail | 60 seconds |
| **Total (server -> inbox)** | **62 seconds** |

FormBridge's API was fast. The email was being delivered by Resend in normal time. So where was the extra delay?

The answer was hiding in plain sight: **PHP was the bottleneck.**

## The Root Cause

Heavenly Wonders' PHP code was using a `while(true)` loop to solve the FormBridge Proof-of-Work challenge — a loop that computes SHA-256 hashes until it finds a nonce with the required number of leading zeros.

Here's the problem: PHP is **very slow** at SHA-256 hashing compared to a modern browser's JavaScript engine (V8, SpiderMonkey, JavaScriptCore).

| Environment | Hashes per second |
|---|---|
| PHP 8.x (average) | ~50,000/sec |
| Chrome's V8 engine | ~2,000,000/sec |

**That's a 40x difference.** What took 30 seconds in PHP took 0.7 seconds in the browser.

Compounding the issue: Truehost, their shared hosting provider, **throttles long-running PHP scripts** (common practice for shared hosting). So even after the PoW was solved, their server was adding another 30+ seconds of artificial delay.

**Two bottlenecks, both server-side. Neither had anything to do with FormBridge or Resend.**

## The Solution: Move the trigger to the browser

The team redesigned their password reset flow:

Admin clicks "Forgot Password" -> Browser sends email address to PHP script -> PHP generates 6-digit code + saves it -> PHP returns code to browser -> Browser solves PoW (in JavaScript) -> Browser sends email via FormBridge API -> Admin receives reset code.

The key change: **PHP no longer solves the PoW challenge or sends the email.** It only does the sensitive work (generating and validating codes). The browser does the fast work (solving PoW, sending the email request).

The result: **email delivery dropped from 60 seconds to 2-3 seconds.**

## Why this works

This isn't a hack. It's how FormBridge was designed to be used.

FormBridge uses Proof-of-Work specifically because it's the fastest and most privacy-respecting way to stop spam bots. But PoW is only fast when it runs on a modern JavaScript engine — not on a shared-hosting PHP server.

The design pattern:

1. **Sensitive logic** (code generation, validation) -> server
2. **Fast logic** (PoW solving, API calls) -> browser
3. **Results** (email delivery, confirmation) -> both

By splitting the work this way, Heavenly Wonders got the best of both worlds: secure server-side logic + fast client-side performance.

## The Results

| Before | After |
|---|---|
| 60+ seconds wait time | 2-3 seconds wait time |
| Occasional 5-minute delays | Consistent 2-3 seconds |
| Admin had to wait and give up | Admin waits 2-3 seconds |

> "The change was night and day. Our users now get their password reset codes within seconds. It's rare to find a form backend flexible enough to allow this kind of optimization — we're grateful we migrated to FormBridge."
> — **Heavenly Wonders Ministry**

## What this means for other FormBridge users

If you're using FormBridge for time-sensitive flows (password resets, 2FA codes, verification links):

1. **Always trigger from the browser**, not from server-side PHP.
2. **Only use the server for what must be secure** (generating secrets, validating tokens).
3. **Let the browser handle the fast stuff** (PoW solving, API calls).

For standard forms (contact forms, prayer requests, newsletter signups), server-side is fine — 60 seconds is acceptable for those use cases.

## About FormBridge

FormBridge is a self-hostable form backend for static sites. It uses Proof-of-Work to stop spam without CAPTCHAs, and it's built on Cloudflare Workers so it's fast everywhere. It's free for up to 100 submissions per month, with paid plans starting at $5/month.

[Try FormBridge](https://formbridge.safarisoftwares.workers.dev)

## About Heavenly Wonders Ministry

Heavenly Wonders Ministry is dedicated to teaching Scripture, equipping believers, and helping people walk in everyday victory through the Word of God.

[Visit heavenlywonders.co.ke](https://heavenlywonders.co.ke)

---

**Published:** https://dev.to/safari_softwares/how-heavenly-wonders-ministry-reduced-email-delivery-from-60-seconds-to-2-seconds-with-formbridge-33ip