<?php

namespace App\Http\Controllers\Api\V10;

use App\Http\Resources\v10\CustomsAlertResource;
use App\Http\Resources\v10\ParcelCourseResource;
use App\Enums\StatementType;
use App\Enums\Status;
use App\Http\Controllers\Controller;
use App\Models\Backend\DeliverymanStatement;
use App\Repositories\Parcel\ParcelInterface;
use App\Repositories\Parcel\ParcelRepository;
use App\Traits\ApiReturnFormatTrait;
use Illuminate\Http\Request;
use App\Http\Requests\Parcel\PartialDeliveryRequest;
use Illuminate\Support\Facades\Validator;

class DeliveryManParcelController extends Controller
{

    use ApiReturnFormatTrait;

    protected $repo;
    public function __construct(ParcelInterface $repo)
    {
        $this->repo = $repo;
    }
    public function index(Request $request)
    {
        try {
            $parcels = $this->repo->deliveryManParcel();
            return $this->responseWithSuccess(__('parcel.title'), ['parcels'=>ParcelCourseResource::collection($parcels)], 200);
        }catch (\Exception $exception){
            return $this->responseWithError(__('parcel.title'), [], 500);

        }
    }


    /** S7 — 404 hors des colis confiés au livreur connecté. */
    private function notOwned($id)
    {
        return !$this->repo->deliveryManOwns($id);
    }

    /**
     * Revue 2026-10-13 — 422 quand le colis confié n'est pas en cours de livraison
     * (`ParcelRepository::COURIER_OUTCOME_FROM`) : rien n'est écrit, et l'app
     * reçoit un refus métier plutôt qu'une panne. Se pose APRÈS `notOwned()`,
     * pour ne pas dire d'un colis d'autrui s'il est en cours ou non.
     */
    private function notConcludable($id)
    {
        return !$this->repo->deliveryManMayConclude($id);
    }

    public function details($id)
    {
        if ($this->notOwned($id)) {
            return $this->responseWithError(__('parcel.parcel_details'), [], 404);
        }

        try {
            // Revue 2026-10-13 : la fiche suit la course confiée, pas l'agence du
            // livreur (`details()` filtre `hub_id` et rendait `null` hors agence).
            $parcel       = $this->repo->deliveryManDetails($id);
            // Revue finale 2026-10-13 (P1) : l'historique sans les lignes `users` des collègues.
            $parcelEvents = $this->repo->deliveryManParcelEvents($id);
            // S95 — le livreur voit l'alerte douanière de SA course (document à
            // collecter au ramassage), comme le marchand depuis S82 : les alertes
            // voyagent avec le colis déjà vérifié par `notOwned()`. Un domestique rend [].
            $alertes      = CustomsAlertResource::collection($parcel->customsAlerts()->orderByDesc('id')->get());
            return $this->responseWithSuccess(__('parcel.parcel_details'), ['parcel'=>new ParcelCourseResource($parcel),'parcelEvents'=>$parcelEvents,'customs_alerts'=>$alertes], 200);
        }catch (\Exception $exception){
            return $this->responseWithError(__('parcel.parcel_details'), [], 500);

        }
    }

    public function parcelDelivered($id,Request $request)
    {
        if ($this->notOwned($id)) {
            return $this->responseWithError(__('parcel.error_msg'), [], 404);
        }
        if ($this->notConcludable($id)) {
            return $this->responseWithError(__('parcel.courier_outcome_refused'), [], 422);
        }
        try {
            // Le retour du repository etait ignore : l'app annoncait « livre »
            // meme quand rien n'avait ete ecrit. Depuis que l'etape refuse une
            // seconde livraison, ce silence ferait croire au livreur qu'un
            // renvoi a bien enregistre quelque chose.
            // Le statut est relu sous verrou dans la transaction (revue finale, P1).
            if(!$this->repo->parcelDelivered($id, $request, ParcelRepository::COURIER_OUTCOME_FROM)){
                return $this->responseWithError(__('parcel.error_msg'), [], 422);
            }

            return $this->responseWithSuccess(__('parcel.delivered_success'), [], 200);
        } catch (\Exception $exception) {
            return $this->responseWithError(__('parcel.error_msg'), [], 500);
        }
    }

    // Revue 2026-10-13 : `deliveryIncomeExpense()` est retirée — méthode morte (aucune
    // route) qui livrait un colis par `parcelDelivered()` sans contrôle de propriété
    // ni de statut ; une route qui l'aurait reprise aurait rouvert le trou S7.

    public function parcelPartialDelivered($id, Request $request)
    {
        $validator = Validator::make($request->all(), (new PartialDeliveryRequest())->rules());

        if ($validator->fails()) {
            return $this->responseWithError(__('parcel.required'), ['message' => $validator->errors()], 422);
        }
        if ($this->notOwned($id)) {
            return $this->responseWithError(__('parcel.error_msg'), [], 404);
        }
        if ($this->notConcludable($id)) {
            return $this->responseWithError(__('parcel.courier_outcome_refused'), [], 422);
        }

        try {
            if(!$this->repo->parcelPartialDelivered($id, $request, ParcelRepository::COURIER_OUTCOME_FROM)){
                return $this->responseWithError(__('parcel.error_msg'), [], 422);
            }

            return $this->responseWithSuccess(__('parcel.partial_delivered_success'), [], 200);
        }catch (\Exception $exception) {
            return $this->responseWithError(__('parcel.error_msg'), [], 500);

        }
    }


}
