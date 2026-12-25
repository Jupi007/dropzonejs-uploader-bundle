Upgrade from 4.x to 5.0
=======================

If you only use the `#[MapDropzoneJsUpload]` attribute, check the first section. The others are about the PHP API.

Behavior
--------

- **The response of the controller is sent as is.** It was replaced by `SUCCESS` when its status code was 200.
- **The controller isn't called anymore when the upload fails.** `null` now only means that some chunks are missing.
- The upload is handled after the attributes of the controller, such as `#[IsGranted]`, instead of before them. The file
  can't be used as their subject anymore.
- The argument must be typed `?UploadedFile`, a `LogicException` is thrown otherwise.
- Failures are rendered as `text/plain`. Their status code may be 409, 413 or 500 in addition to 400.
- `dzuuid` must be a UUID, which is the case unless you customized it on the client side.
- The assembled file is removed at the end of the request if the controller hasn't moved it.
- The interrupted uploads are removed from the temp dir after 24 hours, see the `upload_ttl` option.
- When the controller fails, the whole file must be sent again: retrying its last chunk is rejected.
- When a chunk is sent again after the upload succeeded, the previous response is sent without calling the controller.
- The chunks of an upload must all be sent by the same user to the same URL.
- A temporary cookie limited to the upload URL is added to the responses of the chunked uploads.
- The bundle doesn't log anything by itself anymore, and the `dropzone_uploader` Monolog channel is removed. Failures are
  logged by Symfony, like any other exception.
- The chunked uploads in progress during the deployment are lost.

Requirements
------------

- PHP 8.2 and Symfony 6.3 are the minimum versions.

PHP API
-------

| 4.x | 5.0 |
|---|---|
| `jupi.dropzone_js_upload_manager` service | `Jupi\DropzoneJsUploaderBundle\Service\UploadManager` service, which can be autowired |
| `UploadManager::handleCurrentRequest()` | `UploadManager::handle(Request $request)` |
| `UploadManager::isUploadFailed()`, `getUploadFailedMessage()`, `throwUploadFailed()` | Catch or throw `UploadFailedException` |
| `UploadManager::isCurrentRequestHandled()`, `reset()` | Removed, the service is stateless |
| `Exception\BadDropzoneRequest` | `Exception\UploadFailedException` |
| `Request\DropzoneChunkedRequest` | `Chunk\Chunk` |
| `EventSubscriber\KernelSubscriber` | `EventListener\UploadFailedListener` (internal) |

The classes of the bundle are now final.
