<?php

namespace App\Http\Controllers;

use App\Models\Template;
use App\Models\OfferLetter;
use App\Models\ResignLetter;
use Illuminate\Http\Request;
use Lang, Validator, Auth, Notification, Mail;
use App\Models\User;
use Dompdf\Dompdf;
use Exception;
use PDF;
use Carbon\Carbon;
use App\Models\GenericLetter;
use Illuminate\Support\Str;


class TemplateController extends Controller
{
    protected $request;
    protected $response;
    protected $user;
    protected $validateRequest;
    protected $template;

    function __construct(Request $request, Validator $validateRequest, User $user, Template $template)
    {
        $this->request = $request;
        $this->user = $user;
        $this->validateRequest = $validateRequest;
        $this->template = $template;
    }


    public function addTemplate()
    {
        $this->response['status'] = false;
        try {
            
            $validateRequest = $this->validateRequest::make($this->request->all(), [
                'title' => 'required',
                'letters' => 'required',
                'templates' => 'required|array',
                'templates.*.label' => 'required|string',
                'templates.*.type' => 'required|string'
            ]);
    
            if ($validateRequest->fails()) {
                $this->response['status'] = false;
                $this->response['message'] = Lang::get('messages.400');
                $this->response['error'] = $validateRequest->errors();
                return response()->json($this->response, 400);
            }
    
            $templateData = $this->request->input('templates');
    
            foreach ($templateData as &$template) {
                $template['label'] = Str::of($template['label'])->replace('_', ' ')->title();
            }
    
            $saveTemplate = $this->template->saveTemplate([
                'title' => $this->request->input('title'),
                'letters' => $this->request->input('letters'),
                'templates' => $templateData 
            ]);
    
            if (isset($saveTemplate) && $saveTemplate !== false) {
                $this->response['status'] = true;
                $this->response['message'] = Lang::get('messages.201');
                return response()->json($this->response, 201);
            }
    
            $this->response['message'] = Lang::get('messages.500');
        } catch (Exception $e) {
            $this->response['status'] = false;
            $this->response['message'] = $e->getMessage();
        }
        return response()->json($this->response, 500);
    }


    public function updateTemplate(Request $request, $id)
    {
        $this->response['status'] = false;
        try {
            $validateRequest = $this->validateRequest::make($request->all(), [
                'template_name' => 'required',
                'letters' => 'required',
                'templates' => 'required|array',
                'templates.*.label' => 'required|string',
                'templates.*.type' => 'required|string'
            ]);
    
            if ($validateRequest->fails()) {
                $this->response['message'] = Lang::get('messages.400');
                $this->response['error'] = $validateRequest->errors();
                return response()->json($this->response, 400);
            }
    
            $template = Template::find($id);
            if (!$template) {
                $this->response['message'] = Lang::get('messages.not_found');
                return response()->json($this->response, 404);
            }
    
            $templateData = $request->input('templates');

            foreach ($templateData as &$templateItem) {
                $templateItem['label'] = Str::of($templateItem['label'])->replace('_', ' ')->title();
            }
    
    
            $template->update([
                'template_name' => $request->input('template_name'),
                'letters' => $request->input('letters'),
                'templates' => $templateData
            ]);
    
            $this->response['status'] = true;
            $this->response['message'] = Lang::get('messages.200');
            $this->response['data'] = $template;
            return response()->json($this->response, 200);
        } catch (Exception $e) {
            $this->response['message'] = $e->getMessage();
            return response()->json($this->response, 500);
        }
    }

    public function updateTemplateStatus()
    {
        $this->response['status'] = false;
        try {
            $templateId = $this->request->input('id');
            $newStatus = $this->request->input('status');
    
            $template = $this->template->find($templateId);
            if (isset($template) && $template !== null) {
                $templateSlug = $template->slug;

                $existingTemplate = Template::where('slug', $templateSlug)->where('status', 1)->first();
                if ($newStatus == 1 && $existingTemplate && $existingTemplate->id != $templateId) {
                    $this->response['message'] = Lang::get('Already same template activated , Disable that template after you can active this template.');
                    return response()->json($this->response, 400);
                }

                Template::where('slug', $templateSlug)->update(['status' => 0]);

                $template->status = $newStatus;
                if ($template->save()) {
                    $this->response['status'] = true;
                    $this->response['message'] = Lang::get('messages.200');
                    return response()->json($this->response, 200);
                }
            }
            $this->response['message'] = Lang::get('messages.500');
        } catch (Exception $e) {
            $this->response['status'] = false;
        }
        return response()->json($this->response);
    }


    public function download( $offerLetterId)
    {
        $offerLetter = OfferLetter::find($offerLetterId);
        $template = Template::where('status', 1)
        ->where('slug', 'offer-letter')
        ->first();
        
        $imagePath = public_path('uploads/company_logo/p-trans (1).png');
        $imageData = file_get_contents($imagePath);
        $base64Image = 'data:image/png;base64,' . base64_encode($imageData);
        $todayDate = date('d-m-Y');
        $dateOfJoin = Carbon::parse($offerLetter->date_of_join)->format('d-m-Y');
    
        $var = ['--candidate_name--', '--designation--',  '--date_of_join--', '--monthly_salary--', '--location--', '--image_path--', '--today_date--'];
        $var1 = [$offerLetter->candidate_name, $offerLetter->designation, $dateOfJoin, $offerLetter->monthly_salary, $offerLetter->location, '<img src="' . $base64Image . '" style="height: 80px; width: 200px; position: absolute; top: 0; right: 0;">', $todayDate];
        $content1 = $template->letters;
        $content = str_replace($var, $var1, $content1);
    
        $dompdf = new Dompdf();
        $dompdf->loadHtml($content);
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();
        
        $pdfContent = $dompdf->output();
    
        return response($pdfContent)
            ->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', 'attachment; filename="offer_letter.pdf"');
    }


// public function downloadnew($letterId, $type)
// {
//     $this->response['status'] = false;
//     try {
//         $genericLetter = GenericLetter::find($letterId);
//         if (!$genericLetter || $genericLetter->type !== $type) {
//             $this->response['message'] = Lang::get('messages.not_found');
//             return response()->json($this->response, 404);
//         }

//         $template = Template::where('status', 1)
//             ->where('slug', Str::slug($type))
//             ->first();

//         if (!$template) {
//             $this->response['message'] = 'Invalid letter type';
//             return response()->json($this->response, 400);
//         }

//         $data = $genericLetter->data;
//         // dd($data);
//         if (!is_array($data)) {
//             $data = json_decode($data, true);
//         }

//         foreach ($data as $key => $value) {
//             if (is_string($value) && preg_match('/\.(jpg|jpeg|png|gif)$/i', $value)) {
//                 $imagePath = $value;
//                 $imageData = file_get_contents($imagePath);
//                 $base64Image = 'data:image/png;base64,' . base64_encode($imageData);
//                 $data[$key] = '<img src="' . $base64Image . '" style="height: 80px; width: 200px;  top: 0; right: 0;">';
//                 break;
//             }
//         }

//         $todayDate = date('d-m-Y');
//         $data['today_date'] = $todayDate;

//         if ($type === 'Relieving Letter') {
//             $doj = Carbon::parse($data['doj'])->format('d-m-Y');
//             $enddate = Carbon::parse($data['end_date'])->format('d-m-Y');
//             $doj1 = Carbon::parse($data['doj']);
//             $enddate1 = Carbon::parse($data['end_date']);
//             $monthsDiff = $enddate1->diffInMonths($doj1);
//             $years = floor($monthsDiff / 12);
//             $remainingMonths = $monthsDiff % 12;

//             if ($years > 0 && $remainingMonths > 0) {
//                 $result = $years . ' Year ' . $remainingMonths . ' Months';
//             } elseif ($years > 0) {
//                 $result = $years . ' Year';
//             } else {
//                 $result = $remainingMonths . ' Months';
//             }

//             $data['doj'] = $doj;
//             $data['end_date'] = $enddate;
//             $data['result'] = $result;
//         }

//         $placeholders = array_map(function ($key) {
//             return '--' . $key . '--';
//         }, array_keys($data));

//         $values = array_values($data);
//         $content = str_replace($placeholders, $values, $template->letters);

//         $dompdf = new Dompdf();
//         $dompdf->loadHtml($content);
//         $dompdf->setPaper('A4', 'portrait');
//         $dompdf->render();

//         $pdfContent = $dompdf->output();

//         return response($pdfContent)
//             ->header('Content-Type', 'application/pdf')
//             ->header('Content-Disposition', 'attachment; filename="' . $type . '.pdf"');
//     } catch (Exception $e) {
//         $this->response['status'] = false;
//         $this->response['message'] = $e->getMessage();
//         return response()->json($this->response, 500);
//     }
// }

public function downloadnew($letterId, $type)
{
    $this->response['status'] = false;
    try {
        $genericLetter = GenericLetter::find($letterId);
        if (!$genericLetter || $genericLetter->type !== $type) {
            $this->response['message'] = Lang::get('messages.not_found');
            return response()->json($this->response, 404);
        }

        $template = Template::where('status', 1)
            ->where('slug', Str::slug($type))
            ->first();

        if (!$template) {
            $this->response['message'] = 'Invalid letter type';
            return response()->json($this->response, 400);
        }

        $data = $genericLetter->data;
        if (!is_array($data)) {
            $data = json_decode($data, true);
        }

        // Transform field labels to snake_case
        $transformedData = [];
        foreach ($data as $key => $value) {
            $newKey = (string) Str::of($key)->lower()->replace(' ', '_');
            $transformedData[$newKey] = $value;
        }
        $data = $transformedData;

        foreach ($data as $key => $value) {
            if (is_string($value) && preg_match('/\.(jpg|jpeg|png|gif)$/i', $value)) {
                $imagePath = $value;
                $imageData = file_get_contents($imagePath);
                $base64Image = 'data:image/png;base64,' . base64_encode($imageData);
                $data[$key] = '<img src="' . $base64Image . '" style="height: 80px; width: 200px;  top: 0; right: 0;">';
                break;
            }
        }

        $todayDate = date('d-m-Y');
        $data['today_date'] = $todayDate;

        if ($type === 'Relieving Letter') {
            $doj = Carbon::parse($data['doj'])->format('d-m-Y');
            $enddate = Carbon::parse($data['end_date'])->format('d-m-Y');
            $doj1 = Carbon::parse($data['doj']);
            $enddate1 = Carbon::parse($data['end_date']);
            $monthsDiff = $enddate1->diffInMonths($doj1);
            $years = floor($monthsDiff / 12);
            $remainingMonths = $monthsDiff % 12;

            if ($years > 0 && $remainingMonths > 0) {
                $result = $years . ' Year ' . $remainingMonths . ' Months';
            } elseif ($years > 0) {
                $result = $years . ' Year';
            } else {
                $result = $remainingMonths . ' Months';
            }

            $data['doj'] = $doj;
            $data['end_date'] = $enddate;
            $data['result'] = $result;
        }

        $placeholders = array_map(function ($key) {
            return '--' . $key . '--';
        }, array_keys($data));

        $values = array_values($data);
        $content = str_replace($placeholders, $values, $template->letters);

        $dompdf = new Dompdf();
        $dompdf->loadHtml($content);
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        $pdfContent = $dompdf->output();

        return response($pdfContent)
            ->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', 'attachment; filename="' . $type . '.pdf"');
    } catch (Exception $e) {
        $this->response['status'] = false;
        $this->response['message'] = $e->getMessage();
        return response()->json($this->response, 500);
    }
}


// public function view($letterId, $type)
// {
//     $this->response['status'] = false;
//     try {
//         $genericLetter = GenericLetter::find($letterId);
//         if (!$genericLetter || $genericLetter->type !== $type) {
//             $this->response['message'] = Lang::get('messages.not_found');
//             return response()->json($this->response, 404);
//         }

//         $template = Template::where('status', 1)
//         ->where('slug', Str::slug($type))
//         ->first();

//     if (!$template) {
//         $this->response['message'] = 'Invalid letter type';
//         return response()->json($this->response, 400);
//     }

//     $data = $genericLetter->data;
//     // dd($data);
//     if (!is_array($data)) {
//         $data = json_decode($data, true);
//     }

//     foreach ($data as $key => $value) {
//         if (is_string($value) && preg_match('/\.(jpg|jpeg|png|gif)$/i', $value)) {
//             $imagePath = $value;
//             $imageData = file_get_contents($imagePath);
//             $base64Image = 'data:image/png;base64,' . base64_encode($imageData);
//             $data[$key] = '<img src="' . $base64Image . '" style="height: 80px; width: 200px;  top: 0; right: 0;">';
//             break;
//         }
//     }

//     $todayDate = date('d-m-Y');
//     $data['today_date'] = $todayDate;

//     if ($type === 'Relieving Letter') {
//         $doj = Carbon::parse($data['doj'])->format('d-m-Y');
//         $enddate = Carbon::parse($data['end_date'])->format('d-m-Y');
//         $doj1 = Carbon::parse($data['doj']);
//         $enddate1 = Carbon::parse($data['end_date']);
//         $monthsDiff = $enddate1->diffInMonths($doj1);
//         $years = floor($monthsDiff / 12);
//         $remainingMonths = $monthsDiff % 12;

//         if ($years > 0 && $remainingMonths > 0) {
//             $result = $years . ' Year ' . $remainingMonths . ' Months';
//         } elseif ($years > 0) {
//             $result = $years . ' Year';
//         } else {
//             $result = $remainingMonths . ' Months';
//         }

//         $data['doj'] = $doj;
//         $data['end_date'] = $enddate;
//         $data['result'] = $result;
//     }

//     $placeholders = array_map(function ($key) {
//         return '--' . $key . '--';
//     }, array_keys($data));

//     $values = array_values($data);
//     $content = str_replace($placeholders, $values, $template->letters);

//     $dompdf = new Dompdf();
//     $dompdf->loadHtml($content);
//     $dompdf->setPaper('A4', 'portrait');
//     $dompdf->render();

//         $pdfContent = $dompdf->output();

//         return response($pdfContent)
//             ->header('Content-Type', 'application/pdf')
//             ->header('Content-Disposition', 'inline; filename="' . $type . '_letter.pdf"');
//     } catch (Exception $e) {
//         $this->response['status'] = false;
//         $this->response['message'] = $e->getMessage();
//         return response()->json($this->response, 500);
//     }
// }


public function view($letterId, $type)
{
    $this->response['status'] = false;
    try {
        $genericLetter = GenericLetter::find($letterId);
        if (!$genericLetter || $genericLetter->type !== $type) {
            $this->response['message'] = Lang::get('messages.not_found');
            return response()->json($this->response, 404);
        }

        $template = Template::where('status', 1)
            ->where('slug', Str::slug($type))
            ->first();

        if (!$template) {
            $this->response['message'] = 'Invalid letter type';
            return response()->json($this->response, 400);
        }

        $data = $genericLetter->data;
        if (!is_array($data)) {
            $data = json_decode($data, true);
        }

        // Ensure keys are strings
        $transformedData = [];
        foreach ($data as $key => $value) {
            $newKey = (string) Str::of($key)->lower()->replace(' ', '_');
            $transformedData[$newKey] = $value;
        }
        $data = $transformedData;

        foreach ($data as $key => $value) {
            if (is_string($value) && preg_match('/\.(jpg|jpeg|png|gif)$/i', $value)) {
                $imagePath = $value;
                $imageData = file_get_contents($imagePath);
                $base64Image = 'data:image/png;base64,' . base64_encode($imageData);
                $data[$key] = '<img src="' . $base64Image . '" style="height: 80px; width: 200px;  top: 0; right: 0;">';
                break;
            }
        }

        $todayDate = date('d-m-Y');
        $data['today_date'] = $todayDate;

        if ($type === 'Relieving Letter') {
            $doj = Carbon::parse($data['doj'])->format('d-m-Y');
            $enddate = Carbon::parse($data['end_date'])->format('d-m-Y');
            $doj1 = Carbon::parse($data['doj']);
            $enddate1 = Carbon::parse($data['end_date']);
            $monthsDiff = $enddate1->diffInMonths($doj1);
            $years = floor($monthsDiff / 12);
            $remainingMonths = $monthsDiff % 12;

            if ($years > 0 && $remainingMonths > 0) {
                $result = $years . ' Year ' . $remainingMonths . ' Months';
            } elseif ($years > 0) {
                $result = $years . ' Year';
            } else {
                $result = $remainingMonths . ' Months';
            }

            $data['doj'] = $doj;
            $data['end_date'] = $enddate;
            $data['result'] = $result;
        }

        $placeholders = array_map(function ($key) {
            return '--' . $key . '--';
        }, array_keys($data));

        $values = array_values($data);
        $content = str_replace($placeholders, $values, $template->letters);

        $dompdf = new Dompdf();
        $dompdf->loadHtml($content);
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        $pdfContent = $dompdf->output();

        return response($pdfContent)
            ->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', 'inline; filename="' . $type . '_letter.pdf"');
    } catch (Exception $e) {
        $this->response['status'] = false;
        $this->response['message'] = $e->getMessage();
        return response()->json($this->response, 500);
    }
}


    public function viewofferletterbytemplate($offerLetterId)
    {
        $offerLetter = OfferLetter::find($offerLetterId);
        $template = Template::where('status', 1)
        ->where('slug', 'offer-letter')
        ->first();

        $imagePath = public_path('uploads/company_logo/p-trans (1).png');
        $imageData = file_get_contents($imagePath);
        $base64Image = 'data:image/png;base64,' . base64_encode($imageData);
        $todayDate = date('d-m-Y');
        $dateOfJoin = Carbon::parse($offerLetter->date_of_join)->format('d-m-Y');
    
        $var = ['--candidate_name--', '--designation--',  '--date_of_join--', '--monthly_salary--', '--location--', '--image_path--', '--today_date--'];
        $var1 = [$offerLetter->candidate_name, $offerLetter->designation, $dateOfJoin, $offerLetter->monthly_salary, $offerLetter->location, '<img src="' . $base64Image . '" style="height: 80px; width: 200px; position: absolute; top: 0; right: 0;">', $todayDate];
        $content1 = $template->letters;
        $content = str_replace($var, $var1, $content1);
    
        $dompdf = new Dompdf();
        $dompdf->loadHtml($content);
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();
        
        $pdfContent = $dompdf->output();
    
        return response($pdfContent)
            ->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', 'attachment; filename="offer_letter.pdf"');
    }
    
    public function downloadResignLetter($resignLetterId)
    {
        $resignLetter = ResignLetter::find($resignLetterId);
        $template = Template::where('status', 1)
        ->where('slug', 'relieving-letter')
        ->first();

        $imagePath = public_path('uploads/company_logo/p-trans (1).png');
        $imageData = file_get_contents($imagePath);
        $base64Image = 'data:image/png;base64,' . base64_encode($imageData);
        $todayDate = date('d-m-Y');
        $doj = Carbon::parse($resignLetter->doj)->format('d-m-Y');
        $enddate = Carbon::parse($resignLetter->end_date)->format('d-m-Y');
        $doj1 = Carbon::parse($resignLetter->doj);
        $enddate1 = Carbon::parse($resignLetter->end_date);
        $monthsDiff = $enddate1->diffInMonths($doj1);
        $years = floor($monthsDiff / 12);
        $remainingMonths = $monthsDiff % 12;
        
        if ($years > 0 && $remainingMonths > 0) {
            $result = $years . ' Year ' . $remainingMonths . ' Months';
        } elseif ($years > 0) {
            $result = $years . ' Year';
        } else {
            $result = $remainingMonths . ' Months';
        }

        $var = ['--candidate_name--', '--location--',  '--designation--', '--end_date--', '--image_path--', '--today_date--','--mobileNo--','--doj--','--result--'];
        $var1 = [$resignLetter->candidate_name, $resignLetter->location, $resignLetter->designation,$enddate, '<img src="' . $base64Image . '" style="height: 80px; width: 200px; position: absolute; top: 0; right: 0;">',$todayDate, $resignLetter->mobileNo, $doj,  $result, ];
        $content1 = $template->letters;
        $content = str_replace($var, $var1, $content1);
    
        $dompdf = new Dompdf();
        $dompdf->loadHtml($content);
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();
        
        $pdfContent = $dompdf->output();
    
        return response($pdfContent)
            ->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', 'attachment; filename="Relieving_letter.pdf"');
    }

    public function viewResignLetter($resignLetterId)
    {
        $resignLetter = ResignLetter::find($resignLetterId);
        $template = Template::where('status', 1)
        ->where('slug', 'relieving-letter')
        ->first();

        $imagePath = public_path('uploads/company_logo/p-trans (1).png');
        $imageData = file_get_contents($imagePath);
        $base64Image = 'data:image/png;base64,' . base64_encode($imageData);
        $todayDate = date('d-m-Y');
        $doj = Carbon::parse($resignLetter->doj)->format('d-m-Y');
        $enddate = Carbon::parse($resignLetter->end_date)->format('d-m-Y');
        $doj1 = Carbon::parse($resignLetter->doj);
        $enddate1 = Carbon::parse($resignLetter->end_date);
        $monthsDiff = $enddate1->diffInMonths($doj1);
        $years = floor($monthsDiff / 12);
        $remainingMonths = $monthsDiff % 12;
        
        if ($years > 0 && $remainingMonths > 0) {
            $result = $years . ' Year ' . $remainingMonths . ' Months';
        } elseif ($years > 0) {
            $result = $years . ' Year';
        } else {
            $result = $remainingMonths . ' Months';
        }

        $var = ['--candidate_name--', '--location--',  '--designation--', '--end_date--', '--image_path--', '--today_date--','--mobileNo--','--doj--','--result--'];
        $var1 = [$resignLetter->candidate_name, $resignLetter->location, $resignLetter->designation,$enddate, '<img src="' . $base64Image . '" style="height: 80px; width: 200px; position: absolute; top: 0; right: 0;">',$todayDate, $resignLetter->mobileNo, $doj,  $result, ];
        $content1 = $template->letters;
        $content = str_replace($var, $var1, $content1);
    
        $dompdf = new Dompdf();
        $dompdf->loadHtml($content);
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();
        
        $pdfContent = $dompdf->output();
    
        return response($pdfContent)
            ->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', 'inline; filename="Relieving_letter.pdf"');
    }

    public function getAllTemplates()
    {
        $this->response['status'] = false;
        try {
            $templates = Template::all();

            if (isset($templates) && $templates !== null) {
                $this->response['status'] = true;
                $this->response['message'] = Lang::get('messages.200');
                $this->response['data'] = $templates;
                return response()->json($this->response, 200);
            }
            $this->response['message'] = Lang::get('messages.404');
            return response()->json($this->response, 404);
        } catch (Exception $e) {
            $this->response['status'] = false;
            return response()->json($this->response, 500);
        }
    }

    public function getTemplateById($id)
    {
        $this->response['status'] = false;
        try {
            $template = Template::find($id);
    
            if (isset($template) && $template !== null) {
                // Transform the label back to slug format
                $templateData = $template->templates;
                foreach ($templateData as &$templateItem) {
                    $templateItem['label'] = Str::of($templateItem['label'])->lower()->replace(' ', '_');
                }
                $template->templates = $templateData;
    
                $this->response['status'] = true;
                $this->response['message'] = Lang::get('messages.200');
                $this->response['data'] = $template;
                return response()->json($this->response, 200);
            }
            $this->response['message'] = Lang::get('messages.404');
            return response()->json($this->response, 404);
        } catch (Exception $e) {
            $this->response['status'] = false;
            return response()->json($this->response, 500);
        }
    }

    public function deleteTemplate($id)
{
    $this->response['status'] = false;
    try {
        $template = Template::find($id);
        if (!$template) {
            $this->response['message'] = Lang::get('messages.not_found');
            return response()->json($this->response, 404);
        }

        $template->forceDelete();
        $this->response['status'] = true;
        $this->response['message'] = Lang::get('messages.200');
        return response()->json($this->response, 200);
    } catch (Exception $e) {
        $this->response['status'] = false;
        $this->response['message'] = Lang::get('messages.500');
        return response()->json($this->response, 500);
    }
}

}
