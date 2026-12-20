---
sidebar_position: 5
sidebar_label: Moderate reviews
description: The review queue — approving, editing and removing customer product reviews.
---

# Moderate reviews

> **Audience:** store admins · **Scope:** the Reviews screen · **Last reviewed:** 2026-12-17

**What this does** — Customer reviews go through you before the world sees them: new submissions
arrive **unpublished**, and nothing shows on the storefront until you activate it.

## Before you start

- Reviews must be enabled: **Settings → Reviews → Reviews for Products**, and the product's own
  **Enable Reviews** switch. Set the **review notification email address** there too, so new
  submissions alert you instead of waiting to be discovered.

## Steps

1. Go to **Reviews**:

   ![The Reviews list](./img/reviews.jpeg)

2. Unpublished rows are the queue. Open one to read the **name**, star **rating**, **comment**,
   **product** and **language**.
3. Then either:
   - **Approve** — set it **Active** (from the form, or the check in the list row). It appears
     on the product immediately and counts into the star average.
   - **Edit first** — trim personal data or fix formatting, then activate. Keep edits light; a
     review is the customer's voice.
   - **Remove** — delete spam or abuse.

## What happens next

Active reviews show at the end of the product's page, newest first, with the average and the number of reviews under the
product's name; the product list shows the same stars. A product without a page of its own has its reviews on a page by
themselves. Deactivating a review later removes it from the storefront but keeps it in the list.

## Good to know

- A review shows in **every language** of the shop, its text marked with the language it was written in.
- A review you enter yourself with **No rating** shows without stars and does not count into the average.
- Any visitor can submit a review; nobody checks whether they bought the product, and the page says so ("We do not check
  whether the person bought the product."). If you do check - compare the reviewer's name with
  [customers](manage-customers.md) and orders - change that sentence: text `REVIEWS_CHECK_NOTE` in the language overrides.
- One address can send five reviews an hour (system variable `rate_limit_review`, `"5/3600"`; `"0"` switches the limit off).
- No reviews showing at all despite active ones? Check the two enable switches (global and
  per-product) before suspecting the reviews themselves.
