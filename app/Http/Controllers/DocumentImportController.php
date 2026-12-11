<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Services\DocumentImporter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class DocumentImportController extends Controller
{
    public function __invoke(Request $request, DocumentImporter $importer): RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'max:2048', 'extensions:'.implode(',', DocumentImporter::EXTENSIONS)],
        ], [
            'file.required' => 'Choose a file to import.',
            'file.max' => 'Files must be 2 MB or smaller.',
            'file.extensions' => 'Only .txt, .md and .docx files can be imported.',
            'file.uploaded' => 'The upload failed. Files must be 2 MB or smaller.',
        ]);

        try {
            $imported = $importer->import($request->file('file'));
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['file' => $e->getMessage()]);
        }

        $document = new Document($imported);
        $document->owner()->associate($request->user());
        $document->save();

        return to_route('documents.show', $document)->with('success', 'File imported. You can edit it now.');
    }
}
