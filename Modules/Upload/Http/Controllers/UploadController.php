<?php

namespace Modules\Upload\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Intervention\Image\Facades\Image;
use Modules\Upload\Entities\Upload;
use Modules\Upload\Support\DropzoneFile;

class UploadController extends Controller
{

    public function filepondUpload(Request $request) {
        $request->validate([
            'image' => 'required|image|mimes:png,jpeg,jpg'
        ]);

        if ($request->hasFile('image')) {
            $uploaded_file = $request->file('image');
            // Phần mở rộng theo MIME thực của nội dung, không tin tên file client gửi.
            $extension = strtolower((string) $uploaded_file->guessExtension());
            abort_unless(in_array($extension, ['png', 'jpg', 'jpeg'], true), 422, 'Chỉ chấp nhận ảnh PNG hoặc JPG.');
            $filename = now()->timestamp . '.' . $extension;
            $folder = uniqid() . '-' . now()->timestamp;

            $file = Image::make($uploaded_file)->encode($extension);

            Storage::put('temp/' . $folder . '/' . $filename, $file);

            Upload::create([
                'folder'   => $folder,
                'filename' => $filename
            ]);

            return $folder;
        }

        return false;
    }


    public function filepondDelete(Request $request) {
        $upload = Upload::where('folder', $request->getContent())->first();

        if (!$upload) {
            return response(null);
        }

        Storage::deleteDirectory('temp/' . $upload->folder);
        $upload->delete();

        return response(null);
    }


    public function dropzoneUpload(Request $request) {
        abort_if(Gate::none(['create_products', 'edit_products']), 403);

        $request->validate([
            'file' => [
                'required',
                'file',
                'image',
                'mimes:' . implode(',', DropzoneFile::ALLOWED_EXTENSIONS),
                'max:5120',
            ],
        ]);

        $file = $request->file('file');

        // Phần mở rộng lấy theo MIME thực của nội dung file, không theo tên do client gửi.
        $extension = strtolower((string) $file->guessExtension());
        if (!in_array($extension, DropzoneFile::ALLOWED_EXTENSIONS, true)) {
            throw ValidationException::withMessages([
                'file' => 'Chỉ chấp nhận ảnh JPG, PNG hoặc WEBP.',
            ]);
        }

        $filename = DropzoneFile::generateName($extension);

        Storage::putFileAs(DropzoneFile::DIRECTORY, $file, $filename);

        return response()->json([
            'name'          => $filename,
            'original_name' => $file->getClientOriginalName(),
        ]);
    }

    public function dropzoneDelete(Request $request) {
        abort_if(Gate::none(['create_products', 'edit_products']), 403);

        $request->validate([
            'file_name' => ['required', 'string', 'max:100'],
        ]);

        $fileName = $request->input('file_name');

        // Chỉ xóa file tạm do chính dropzone sinh ra; tên lạ (ví dụ "../public/1/x.jpg") bị bỏ qua.
        DropzoneFile::delete($fileName);

        return response()->json($fileName, 200);
    }
}
