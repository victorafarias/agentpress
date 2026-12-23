# Images and files

How to add images and use them.

If the file is on a public https address, the server fetches it:

`media_upload` with `{"url": "https://…/porch.jpg", "file_name": "porch-in-winter.jpg", "alt": "Porch with a hammock, in winter"}`

If the file is on your computer, call it without `url` to get a temporary address, then send the file once:

```json media_upload
{"file_name": "porch-in-winter.jpg", "alt": "Porch with a hammock, in winter"}
```

`curl -T porch.jpg "<upload_url>"`

The answer has the media `id`. Use it in the `image` props of blocks and in the `image` fields of types.

## Rules

- Always describe the image in `alt`, in the site language. Say what is in it, not "image of".
- Look in `media_search` before uploading: the file may already be there.
- Images are rewritten and served in several sizes. Send the largest version you have, up to 30 MB.
- `media_update` sets the focal point, which stays visible when the image is cropped.
- `visibility: members` keeps the file out of the public folder. Only signed-in members open it. `groups` limits it to some of them.
- Accepted: JPEG, PNG, WebP, AVIF, GIF, SVG, PDF, MP4, WebM and MP3.
- Do not use images without permission, and do not invent photos of a real place.
