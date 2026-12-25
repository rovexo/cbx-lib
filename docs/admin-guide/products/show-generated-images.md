---
sidebar_position: 6.1
sidebar_label: Generated images and 3D
description: Let a program of your own draw each configuration - as an image, or as a 3D model customers can turn around.
---

# Show generated images and 3D models

> **Available from CBX 4.1.0.** CBX 4.0.x has only composite images.

> **Audience:** store admins · **Scope:** the visualization **Generated image**, per product and for all products · **Last reviewed:** 2026-12-24

With a generated image, a program gets what the customer chose and sends back the matching image, or a 3D model the
customer can turn around. It suits products a stack of images cannot show: made to measure, or with more combinations
than anybody can draw. For a few answers with artwork of their own, a [composite image](set-up-the-visual-preview.md) is
less work. To see what is possible, turn the examples on [our 3D page](https://www.cbx-configurator.com/en/3d-visualization).

![A pergola made to measure: the 3D model beside the fields for width, depth and height](./img/storefront-3d-model.webp)

## What you need

**Somebody has to make the images.** There are two ways, both for a developer:

- **A program at a web address** - a render service, a CAD system, a script on any server. CBX sends the selections there
  and gets the image back. Give your developer this page:
  [The image endpoint](../../technical/com_configbox_visualization_endpoint.md).
- **A renderer in your store** - a few lines of PHP in your customization folder, without another server:
  [Visualization renderers](../../customization/com_configbox_visualization_renderers.md). It becomes a choice of its own.

The program recognises questions by their **internal name** and answers by their **SKU**. Fill both in before you begin.

## Set it up for one product

1. Open the product (**CBX → Products**) and scroll to **Visualization**.
2. In **What type of visualization do you want to use?** choose **Generated image**.
3. In **Who makes the image?** choose **A program at a web address**, or your developer's renderer.
4. For a program, enter:
   - **Web address** - where CBX sends the selections.
   - **Signing secret** - optional: a password only you and the program know. The program sees by it that a request comes
     from your store.
   - **Authorization header** - only if the program asks for one, for example `Bearer` and a key.
   - **Wait at most (seconds)** - 10 unless you change it.
5. Press **Make an image**. CBX asks with the settings as they are typed, saved or not, and the product's default answers.
   You see the image or the reason why there is none; **What was sent** opens the request, for your developer.
6. Save.

## One program for all products

Enter it once in **CBX → Settings → Generated product images**. Then choose, on each product, **Generated image** and **As in the
Settings**. A product can still name a program of its own.

## What customers see

- The image stands beside the questions and changes with each answer. While a new one is made, the one before stays, with
  the words "Updating the image…".
- A **3D model** can be turned with the mouse or a finger and made bigger with the wheel or two fingers.
- With the image beside the questions, it stays in view while customers scroll. On a phone it scrolls with the page.
- The cart and the checkout show the image too. A program that sends only a 3D model leaves these with the product image. On
  Magento, the cart is Magento's own and shows its product image.
- **When there is no image** - the program is down, too slow, or cannot draw the selections - the product image shows, with
  the sentence "The image does not show your selections at the moment." Customers can always go on and order.

## Good to know

- **CBX keeps each image for 30 days** and asks again only for a configuration it has not seen. After you changed how the
  program draws, press **Discard all kept images** in the Settings. Changing the settings does the same.
- After a failure CBX leaves the program alone for half a minute, so that a broken one does not slow the shop down.
- The last failure shows on the product and in the Settings, above **Make an image**.
- The program gets the product and the selections, and nothing about the customer or the price. What a customer types into
  a text question (an engraving, for example) is a selection, so it is sent.

## Related

- [Set up the visual preview](set-up-the-visual-preview.md) - composite images
- [The image endpoint](../../technical/com_configbox_visualization_endpoint.md) - for developers
- [Visualization renderers](../../customization/com_configbox_visualization_renderers.md) - for developers
