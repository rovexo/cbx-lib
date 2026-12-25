# The Image Endpoint - Generated Images and 3D Models over HTTP

A product with the visualization **Generated image** shows a picture, or a 3D model, that a program makes from the
customer's selections. This page is for whoever writes that program: what CBX sends, what it takes back, how it checks,
keeps and fails. It also covers the other direction, `POST /cbx-api/v1/visualizations/{renderer}`: this store's own
renderers, for other programs.

> **Available from CBX 4.1.0.**

To make the pictures inside CBX, without a program of their own, see
`docs/customization/com_configbox_visualization_renderers.md`. The setup in the back office is the admin guide's
`products/show-generated-images.md`.

**Machine-readable:** the store's OpenAPI document (`/cbx-api/v1/openapi.json`) has the request as the webhook
`visualizationRequest` and the shapes as `VisualizationRequest`, `VisualizationSelection`, `VisualizationResponse` and
`VisualizationFile`. The same as JSON Schema: `generated/schemas/visualization/request.json` and `response.json`, served at
`/cbx-api/v1/schemas/visualization/request.json` and `…/response.json`. These public addresses are part of the store API
(add-on `ai`); generated images themselves are in every licence.

---

## 1. The request

`POST` to the address in the settings, `Content-Type: application/json; charset=utf-8`:

```json
{
	"version": 1,
	"test": false,
	"language": "en-GB",
	"product": { "id": 12, "sku": "SHELF", "title": "Shelf" },
	"selections": [
		{
			"questionId": 81, "internalName": "width", "type": "textbox", "title": "Width",
			"selection": "1200", "answerId": null, "sku": "", "text": "1200 mm"
		},
		{
			"questionId": 82, "internalName": "colour", "type": "radiobuttons", "title": "Colour",
			"selection": "417", "answerId": 417, "sku": "OAK", "text": "Oak"
		}
	],
	"size": { "width": 1200, "height": 1200 },
	"extra": {}
}
```

| Field | Type | Meaning |
|---|---|---|
| `version` | integer | Version of this shape, now `1`. It goes up only when a field changes its meaning or goes away. New fields can come at any time: ignore what you do not know. |
| `test` | boolean | `true` when staff press "Make an image". Answer as always. |
| `language` | string | Language of `title` and `text`, for pictures with words in them. |
| `product.id` | integer | The product's ID in this store. |
| `product.sku`, `product.title` | string | The SKU can be empty. |
| `selections` | array | Every question with a selection, in the order of the configurator. A question without one is left out. |
| `selections[].questionId` | integer | The question's ID. |
| `selections[].internalName` | string | The question's internal name. **Go by this one**: it is the same in every language and in every copy of the product. Can be empty. |
| `selections[].type` | string | The question type, for example `radiobuttons`, `dropdown`, `textbox`, `slider`. |
| `selections[].title` | string | The question's title. |
| `selections[].selection` | string | The chosen answer's ID, or what was entered. For an upload a JSON text about the file. |
| `selections[].answerId` | integer or null | The chosen answer's ID; null for an entered value. |
| `selections[].sku` | string | The chosen answer's SKU. **Go by this one** for answers. Can be empty. |
| `selections[].text` | string | What a person reads: the answer's title, or the entered value with its unit. |
| `size` | object | The size the store would like, in pixels. Another one works too. |
| `extra` | object | What the store's own code added (event `onConfigboxVisualizationRequest`). |

There is no customer, no price and no cart in it. Texts a customer typed into a question are selections and are sent.

**Headers**

| Header | When |
|---|---|
| `Accept` | always: JSON, PNG, JPEG, WebP, `model/gltf-binary` |
| `User-Agent` | always: `ConfigBox-Visualization/1` |
| `X-CBX-Signature` | with a signing secret: `t=<unix time>,v1=<hex HMAC-SHA256 of "<t>.<raw body>" with the secret>`, as on webhooks |
| `Authorization` | with an authorization header in the settings, word for word |

Check the signature over the **raw** body, before parsing it, compare in constant time, and refuse one whose time is more
than a few minutes off.

## 2. The answer

Any of these, with a status from 200 to 299:

- **The bare file.** PNG, JPEG, WebP or GLB. CBX looks at the bytes, not at the content type.
- **JSON** with `image`, `model` or both. Each has either `data` (base64) or `url`:

```json
{
	"image": { "url": "/out/8f3a.png" },
	"model": { "data": "Z2xURgIAAAC..." }
}
```

- **`204`**, or both `null`: there is no picture of this configuration. The shop shows the product image and says nothing.

| | `image` | `model` |
|---|---|---|
| Format | PNG, JPEG, WebP | GLB (binary glTF 2.0), everything embedded |
| At most | 10 MB, 8000 pixels a side | 25 MB |
| Shown | configurator, cart, checkout, the assistants | configurator |
| Not taken | SVG, GIF, HTML | Draco, meshopt and KTX2 compression; files that point to other files |

- Send an `image` with every `model`: it stands in the cart and wherever a browser cannot show 3D. Magento's own cart shows the
  Magento product image instead.
- A `url` is fetched once, right away and without a login. It is an address of the public internet, or any address on the
  endpoint's own host; there a path that begins with `/` is enough. Other addresses in a private network are refused.
- An answer wrapped in `data` (`{"data": {"image": …}}`) is read as well.

**The unit of a GLB is the metre, and up is +Y.** CBX shows a model at any size, but augmented reality and other viewers go
by it.

## 3. When it fails

The customer always sees the product image instead, with a sentence that it does not show the selections, and can go on.

| What happens | What CBX makes of it |
|---|---|
| No connection, timeout, 3xx, 5xx, 401, 403, 404, 405, 408, 429 | The program is out of order. Nothing is asked of it for 30 seconds, for any configuration. Redirects are not followed. |
| Another 4xx, a file that is refused | This configuration cannot be drawn. That is kept for this configuration; the others go on. |

The reason (your status and the beginning of the text you send) shows on the product form and in Settings › Generated
product images, and stands in the log `custom_visualization.log`. `application/problem+json` with `detail` is read.

## 4. What is kept

A picture is kept for 30 days under a name made of the settings and the selections, in the public customer data folder
(`visualizations/`). The name cannot be guessed and says nothing about the customer. The same selections are asked for
again only

- after 30 days,
- when the endpoint's settings change,
- after **Settings › Generated product images › Discard all kept images**.

So the same request has to give the same picture. Several customers with the same new configuration cause one request. A
visitor can cause at most 120 new pictures a minute.

Be quick: a customer is waiting. Under a second feels right; the default limit is 10 seconds, the longest 60. A slow
renderer can answer with a rough picture, but CBX does not ask again for a better one.

## 5. An example

Python, nothing but the standard library. It draws nothing: it answers with a picture file named after the SKU.

```python
import hashlib, hmac, json, pathlib
from http.server import BaseHTTPRequestHandler, HTTPServer

SECRET = b"the signing secret"

class Images(BaseHTTPRequestHandler):
    def do_POST(self):
        body = self.rfile.read(int(self.headers["Content-Length"]))
        parts = dict(p.split("=", 1) for p in self.headers.get("X-CBX-Signature", "t=,v1=").split(","))
        expected = hmac.new(SECRET, parts["t"].encode() + b"." + body, hashlib.sha256).hexdigest()
        if not hmac.compare_digest(expected, parts["v1"]):
            return self.answer(401, b"wrong signature")

        chosen = {s["internalName"]: s for s in json.loads(body)["selections"]}
        colour = chosen.get("colour", {}).get("sku", "")
        picture = pathlib.Path("pictures") / f"{colour}.png"

        if not colour.isalnum() or not picture.is_file():
            return self.answer(204, b"")
        self.answer(200, picture.read_bytes(), "image/png")

    def answer(self, status, content, kind="text/plain"):
        self.send_response(status)
        self.send_header("Content-Type", kind)
        self.send_header("Content-Length", str(len(content)))
        self.end_headers()
        self.wfile.write(content)

HTTPServer(("", 8080), Images).serve_forever()
```

Try it without a shop: post the request of §1 with `curl`, or press **Make an image** on the product form, which shows the
request it sent.

## 6. This store as the image endpoint

`POST /cbx-api/v1/visualizations/{renderer}` runs one of the store's own renderers
(`docs/customization/com_configbox_visualization_renderers.md`) on selections another program sends: a second shop, a
print shop, a document generator.

- Needs the add-on `ai` and an API key with `catalog:read` (`Authorization: Bearer …`).
- **The body is the request of §1**, so another CBX store can enter this address as its image endpoint and the key as its
  authorization header. Only `product.id` and `selections` are needed; of a selection only `selection`, and `internalName`
  or `questionId`. Give `answerId` and `sku` too where the renderer goes by them: nothing is looked up.
- The answer follows `Accept`: `image/*` gives the bare picture, `model/gltf-binary` the bare GLB, everything else JSON as in §2, in
  base64 and without the usual `data` envelope.
- `204`: no picture of these selections. `422`: the body or the selections do not fit. `503`: the renderer is out of order.
- The renderer's settings are the product's where that product uses it, else those in the Settings. Nothing is kept.
- `GET /cbx-api/v1/visualizations` lists the renderers. The type "A program at a web address" is never among them: the
  store does not pass requests on.

```bash
curl https://shop.example.com/cbx-api/v1/visualizations/my_shelf \
	-H 'Authorization: Bearer cbx_…' -H 'Accept: image/*' -H 'Content-Type: application/json' \
	-d '{"product":{"id":12},"selections":[{"internalName":"width","selection":"1200"}]}' -o shelf.png
```

## 7. For a storefront of your own

The runtime API has the picture of a running configuration: `configuratorpage/getVisualization`
(`com_configbox_runtime_api.md`). It answers with `state`, `imageUrl` and `modelUrl` and makes the picture if there is none
yet.
