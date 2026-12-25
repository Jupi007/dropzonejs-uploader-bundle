<h1 align="center">Jupi DropzoneJS Uploader Bundle</h1>

An ultra simple Symfony bundle to handle [Dropzone.js](https://github.com/dropzone/dropzone) upload request.

Installation
============

Make sure Composer is installed globally, as explained in the
[installation chapter](https://getcomposer.org/doc/00-intro.md)
of the Composer documentation.

Applications that use Symfony Flex
----------------------------------

Open a command console, enter your project directory and execute:

```console
$ composer require "jupi/dropzonejs-uploader-bundle"
```

Applications that don't use Symfony Flex
----------------------------------------

### Step 1: Download the Bundle

Open a command console, enter your project directory and execute the
following command to download the latest stable version of this bundle:

```console
$ composer require "jupi/dropzonejs-uploader-bundle"
```

### Step 2: Enable the Bundle

Then, enable the bundle by adding it to the list of registered bundles
in the `config/bundles.php` file of your project:

```php
// config/bundles.php

return [
    // ...
    Jupi\DropzoneJsUploaderBundle\JupiDropzoneJsUploaderBundle::class => ['all' => true],
];
```

Usage
=====

Add the `#[MapDropzoneJsUpload]` attribute to a nullable `UploadedFile` argument of your controller to get the uploaded file.

If the upload is chunked, the file is assembled inside a temp folder and the argument is `null` until all the chunks have
been received.

I recommend to use [VichUploaderBundle](https://github.com/dustin10/VichUploaderBundle) to handle the database saving side.

```php
<?php

namespace App\Controller;

use App\Entity\File;
use Doctrine\ORM\EntityManagerInterface;
use Jupi\DropzoneJsUploaderBundle\Attribute\MapDropzoneJsUpload;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class AppController extends AbstractController
{
    #[Route('/upload', name: 'upload', methods: ['POST'])]
    public function upload(
        EntityManagerInterface $em,

        #[MapDropzoneJsUpload]
        ?UploadedFile $file,
    ): Response
    {
        // Some chunks are still missing
        if (null === $file) {
            return new Response(status: Response::HTTP_NO_CONTENT);
        }

        // Assuming it is a correctly configured VichUploadable class
        $entity = new File();
        $entity->setFile($file);

        $em->persist($entity);
        $em->flush();

        return new Response();

        // Available in the "success" event of Dropzone.js
        // return new JsonResponse(['id' => $entity->getId()]);
    }
}
```

Dropzone.js only needs a successful status code. If your own JavaScript code needs some data about the file, such as its
id, return the `JsonResponse` instead and read it from the `success` event:

```js
dropzone.on('success', (file, response) => {
    file.entityId = response.id;
});
```

With `parallelChunkUploads`, `response` is the last one received, which may not be the one containing the `id`. In this
case, look for it inside the responses of the chunks (`file.upload.chunks`).

When the upload fails, the controller isn't called: an `UploadFailedException` is thrown, and rendered as a plain text
response which is displayed by Dropzone.js.

The upload is handled after the attributes of the controller, such as `#[IsGranted]` or `#[IsCsrfTokenValid]`: when they
reject the request, nothing is stored. The file itself can't be used as the `subject` of `#[IsGranted]`, but the other
arguments can.

The attribute accepts two options, which override the bundle configuration:

```php
#[MapDropzoneJsUpload(paramName: 'picture', maxFileSize: 5_000_000)]
?UploadedFile $picture,
```

Outside of a controller argument, use the `Jupi\DropzoneJsUploaderBundle\Service\UploadManager` service.

Configuration
=============

All the options are optional, here are their default values:

```yaml
# config/packages/jupi_dropzone_js_uploader.yaml

jupi_dropzone_js_uploader:
    # Where the chunks are assembled, sys_get_temp_dir() when null
    temp_dir: null

    # Seconds after which the interrupted uploads are removed from the temp dir, 0 to keep them
    upload_ttl: 86400

    # The "paramName" option of Dropzone.js
    param_name: file

    # In bytes, unlimited when not set
    # max_file_size: 100000000
```

Chunked uploads
---------------

The `parallelChunkUploads` and `retryChunks` options of Dropzone.js are supported.

- If your application runs on several servers, `temp_dir` must be shared between them. Otherwise, the upload fails with an
  explicit error. To detect it, a temporary cookie limited to the upload URL is added to the responses. It can't be
  detected when all the chunks are sent at once by `parallelChunkUploads`, or when the browser doesn't send the cookies
  (`withCredentials`).
- Move or copy the file during the request: it's removed from the temp dir at the end of the request.
- When the controller fails, the whole file must be sent again. Retrying its last chunk is rejected with a 409 status
  code.
- The successful responses, including the redirections, are kept for 24 hours inside the `cache.app` pool. If the client didn't receive one and sends
  the file again, it gets the same response and the controller isn't called twice. While the controller is still running,
  the file is rejected with a 409 status code. With several servers, this pool must be shared too.
- An upload belongs to the authenticated user and to the URL it's sent to, so another user can't alter it. Anonymous
  uploads are only identified by the random UUID generated by Dropzone.js.

### Custom storage

To assemble the chunks another way, implement `ChunkStorageInterface` and replace the default service:

```yaml
# config/services.yaml

services:
    Jupi\DropzoneJsUploaderBundle\Chunk\ChunkStorageInterface: '@App\Upload\MyChunkStorage'
```

Upgrading
=========

See [UPGRADE-5.0.md](UPGRADE-5.0.md).
