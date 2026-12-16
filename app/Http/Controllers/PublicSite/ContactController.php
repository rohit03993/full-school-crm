<?php

namespace App\Http\Controllers\PublicSite;

use App\Enums\LeadTagKind;
use App\Enums\LicenseFeature;
use App\Http\Controllers\Controller;
use App\Http\Requests\StorePublicEnquiryRequest;
use App\Models\LeadTag;
use App\Services\EnquiryService;
use App\Support\EnquiryFormClassOptions;
use App\Support\FeatureGate;
use App\Support\UttarPradeshCities;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class ContactController extends Controller
{
    public function __invoke(): View
    {
        return view('public.contact', [
            'classOptions' => EnquiryFormClassOptions::choices(),
            'cities' => UttarPradeshCities::names(),
            'defaultCity' => UttarPradeshCities::DEFAULT,
            'enquiriesEnabled' => FeatureGate::enabled(LicenseFeature::Enquiries),
        ]);
    }

    public function store(StorePublicEnquiryRequest $request, EnquiryService $enquiryService): RedirectResponse
    {
        if (! FeatureGate::enabled(LicenseFeature::Enquiries)) {
            abort(404);
        }

        $validated = $request->validated();
        $choice = (string) $validated['course_choice'];
        $className = EnquiryFormClassOptions::classNameFor($choice);

        $enquiry = $enquiryService->create([
            'name' => $validated['name'],
            'father_name' => $validated['father_name'],
            'mobile' => $validated['mobile'],
            'email' => $validated['email'] ?? null,
            'date_of_birth' => $validated['date_of_birth'] ?? null,
            'gender' => $validated['gender'],
            'course_id' => EnquiryFormClassOptions::courseIdFor($choice),
            'city' => $validated['city'],
            'state' => 'Uttar Pradesh',
            'message' => $validated['message'] ?? null,
        ]);

        if ($className !== null) {
            $tag = LeadTag::query()->firstOrCreate(
                [
                    'kind' => LeadTagKind::ClassName->value,
                    'name_key' => mb_strtolower($className),
                ],
                [
                    'name' => $className,
                ],
            );
            $enquiry->update(['lead_class_tag_id' => $tag->id]);
        }

        return redirect()
            ->route('contact')
            ->with('enquiry_success', [
                'number' => $enquiry->enquiry_number,
                'name' => $enquiry->student->name,
            ]);
    }
}
