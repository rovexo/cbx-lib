# Customization — Visualization Renderers (Generated Images and 3D)

How a product with the visualization **Generated image** gets its picture or 3D model, and how to make it yourself inside
CBX: a small PHP class that becomes a choice of "Who makes the image?" on the product form and in the Settings.

> **Available from CBX 4.1.0.**

Read `com_configbox_customization_overview.md` first. Paths are relative to the component root
`docroot/components/com_configbox/`; `getDirCustomization()` is `KenedoPlatform::p()->getDirCustomization()`. Renderers work
the same on every platform. Component version: **3.8.780**.

**Which way?** If a program outside CBX makes the pictures already, you need no PHP: choose "A program at a web address" and
give its developer `docs/technical/com_configbox_visualization_endpoint.md`. Write a renderer when a few lines of PHP can
draw it, when the pictures are there and only have to be found, or when the other system has an API of its own you cannot
change.

---

## 1. What ships

| Choice | Key | The picture comes from |
|---|---|---|
| As in the Settings | `store` | product form only: what Settings › Generated product images says |
| A program at a web address | `endpoint` | an HTTP request to an address of the store's choice |
| yours | your file's name | what your class returns |

A product stores its choice in `visualization_renderer` and that renderer's settings in `visualization_settings`; the store's
own are the fields of the same name in the Settings. All four can be written over the entity API (`product`, `settings`).
Secrets are stored encrypted and never read back.

## 2. A renderer of your own

| Folder | Class |
|---|---|
| `classes/visualization_renderers/<key>.php` (component) | `ConfigboxVisualizationRenderer<Key>` |
| `<getDirCustomization()>/visualization_renderers/<key>.php` (you) | `CustomVisualizationRenderer<Key>` |

The **file name is the key**: lowercase letters, digits and underscores, starting with a letter, at most 64 characters
(`photo_library` → `CustomVisualizationRendererPhotoLibrary`). Products store the key, so do not rename the file later. The
component's keys and `store` cannot be taken. A file with a mistake in it is skipped; the reason shows above "Make an image".

The smallest one shows photos that are there already, named after the SKUs:

```php
<?php
defined('CB_VALID_ENTRY') or die();

class CustomVisualizationRendererPhotoLibrary extends ConfigboxVisualizationRenderer {

	public function getKey() {
		return 'photo_library';
	}

	public function getLabel() {
		return KText::_('MY_PHOTO_LIBRARY', 'Photo library');
	}

	public function render(ConfigboxVisualizationRequest $request, $settings) {

		$name = preg_replace('/[^A-Za-z0-9_-]/', '', $request->getProductSku().'_'.$request->getSku('colour'));
		$path = KenedoPlatform::p()->getDirCustomization().'/photos/'.$name.'.jpg';

		return is_file($path) ? ConfigboxVisualizationResult::fromImage(file_get_contents($path)) : null;
	}

}
```

A program that copies a renderer into the folder and uses it in the same request calls
`ConfigboxVisualizationRendererRegistry::reset()` in between.

**A complete example** is `docs/customization/examples/visualization_renderers/my_shelf.php`: a shelf to measure, drawn as a
picture and as a 3D model by nothing but PHP, with settings. Copy it into `visualization_renderers/`, open a product with
questions for width, height, depth and colour (and the number of shelves and the back panel, if it has them), choose it,
and press **Make an image**.

### What you can implement

| Method | | For |
|---|---|---|
| `getKey()` | required | the file's name |
| `getLabel()` | required | the choice's name on the forms |
| `render($request, $settings)` | required | the picture (§3, §4) |
| `getConfigFields()` | none | settings of your own, declared like a payment provider's: `name`, `type` (`text`, `select`, `toggle`, `secret`, `info`), `label`, optionally `required`, `choices`, `default`, `helpText`, `tooltip`, `showWhen` |
| `getConfigurationProblem($settings)` | `''` | a sentence about what is missing; the form refuses to save while there is one |
| `getPictureKey($request, $settings)` | the whole request | what decides the picture (§5) |
| `getVersion()` | the file's date | pictures of another version are made again |
| `isAvailableOverApi()` | `true` | `false` keeps other programs from using it (§7) |
| `getOrdering()` | 1000 | the place among the choices |

## 3. What you get: `ConfigboxVisualizationRequest`

| Method | Gives |
|---|---|
| `getNumber('width', 800)` | the entered number, or the chosen answer's SKU where that is a number; else the second argument |
| `getSku('colour')` | the chosen answer's SKU, `''` without one |
| `getText('colour')` | what a person reads: "Oak", "1200 mm" |
| `getSelection('width')` | what was entered, or the answer's ID as text |
| `getSelections()` | all of them, each with `questionId`, `internalName`, `type`, `title`, `selection`, `answerId`, `sku`, `text` |
| `getProductId()`, `getProductSku()`, `getProductTitle()` | the product |
| `getWidth()`, `getHeight()` | the size the store would like, in pixels |
| `getLanguage()` | for pictures with words in them |
| `isTest()` | whether staff are trying it |
| `getExtra()`, `setExtra($name, $value)` | what an observer added (§6) |
| `toArray()` | the request as an endpoint gets it |

Questions are named by their **internal name**. There is no customer and no cart in it, on purpose: pictures are shared
between customers, and other programs may call the renderer.

## 4. What you return: `ConfigboxVisualizationResult`

```php
ConfigboxVisualizationResult::fromImage($png);                     // PNG, JPEG or WebP
ConfigboxVisualizationResult::fromModel($glb);                     // a 3D model alone
ConfigboxVisualizationResult::fromImage($png)->setModel($glb);     // both: best
return null;                                                       // no picture of this configuration
```

- Images: at most 10 MB and 8000 pixels a side. Models: GLB (binary glTF 2.0), at most 25 MB, everything embedded, without
  Draco, meshopt or KTX2 compression. Anything else is refused with a reason.
- Return an image with every model: the cart and the checkout show no 3D. (Magento's own cart shows the Magento product image.)
- **`null`** shows the product image, without a word. **An exception** shows the product image with a sentence that it does
  not show the selections; its message is what staff read. This configuration is not tried again for 30 seconds. When the next
  configuration would fail as well (a service is down), throw
  `new ConfigboxVisualizationException('The render service is down', true)`: then the renderer is left alone for 30 seconds,
  whatever the configuration.

## 5. When it is called

Once per configuration, not once per customer or page view. The result is kept for 30 days in the public customer data folder.
It is made again when the renderer's settings, its `getVersion()` or its `getPictureKey()` change, or after "Discard all kept
images" in the Settings. The page never waits for it.

By default everything in the request decides the picture. Leave out what cannot be seen, and a customer who changes the
delivery option gets the picture at once:

```php
public function getPictureKey(ConfigboxVisualizationRequest $request, $settings) {
	return array($request->getNumber('width'), $request->getNumber('height'), $request->getSku('colour'));
}
```

A renderer that asks another system must give up in good time: set a timeout of a few seconds.

## 6. Events

| Event | Arguments | For |
|---|---|---|
| `onConfigboxVisualizationRenderers` | `&$renderers` | add, replace or take away renderers (key => object) |
| `onConfigboxVisualizationRequest` | `&$request, $key` | give a renderer or an endpoint something more: `$request->setExtra('finish', 'matt')`. It counts for the kept picture. |
| `onConfigboxBeforeVisualization` | `&$result, $request, $key` | set a `ConfigboxVisualizationResult` to answer instead of the renderer |
| `onConfigboxVisualizationMade` | `&$result, $request, $key` | change what was made before it is kept: a watermark, another size |

## 7. Your renderer for other programs

`POST /cbx-api/v1/visualizations/<key>` runs it on selections another program sends (add-on `ai`, an API key with
`catalog:read`), in the shapes of `docs/technical/com_configbox_visualization_endpoint.md` §6. So one store can draw for
several. What comes in is checked for its shape only: treat names and numbers as input from outside, and never use them in a
file path or a command as they are. `isAvailableOverApi()` returning `false` keeps a renderer to the store.

## 8. The configurator

| What | How |
|---|---|
| The block beside the questions | view `generatedvisualization`: templates `default.php` and the part `status.php` (the words while an image is made and when there is none), overridden in `templates/generatedvisualization/` |
| Styles | `.cb-visualization`, `-stage`, `-image`, `-model`, `-status`, `-busy`, `-note`; `.cb-visualization-generated` while a generated image shows, not the product image |
| Size and place | Beside the questions the image or model is 40 % of the screen's height (15 to 26.25rem) and stays in view while the customer scrolls. `--cb-visualization-height` in `custom.css` sets another height, for example `.cb-content { --cb-visualization-height: 50vh; }`. On a phone it stands above the questions and scrolls with them |
| Texts | `VISUALIZATION_BUSY`, `VISUALIZATION_NOT_AVAILABLE` |

Events, all bubbling from `[data-cb-visualization]`:

| Event | `detail` |
|---|---|
| `cbVisualizationLoading` | none |
| `cbVisualizationUpdated` | `state` (`ready`, `none`, `failed`), `imageUrl`, `modelUrl` |
| `cbVisualizationViewer` | `viewer`: the 3D viewer before it is put on the page |

3D models are shown with Google's `<model-viewer>` 4.4.0 (Apache-2.0). It comes with CBX, is served by the store itself, and
is loaded with the first model, so products without one do not carry it. The camera shows the whole product, as large as it fits, after
each change of the model or of the viewer's size, and keeps the customer's turn. Set `camera-orbit` or `camera-target` yourself and CBX
leaves the camera to you. All of the viewer's attributes are yours to set:

```js
document.addEventListener('cbVisualizationViewer', (event) => {
	event.detail.viewer.setAttribute('camera-orbit', '30deg 75deg 105%');
	event.detail.viewer.setAttribute('auto-rotate', '');
});
```

In your own PHP, `ConfigboxVisualization::getForPosition($cartPositionId, ConfigboxVisualization::MODE_VISITOR)` gives the
picture of a cart line (`state`, `imageUrl`, `imagePath`, `modelUrl`, `modelPath`).

## 9. Finding a mistake

- **Make an image** on the product form shows the picture, or the reason in words, and the request under "What was sent".
- The log `custom_visualization.log` names the product and the reason.
- A web server that does not know `.glb` files sends them as `application/octet-stream`. The viewer shows them all the same; for the
  right type, map `glb` to `model/gltf-binary` in the server's list of file types.
- Not among the choices? The reason stands above "Make an image": usually the class name does not fit the file name.
