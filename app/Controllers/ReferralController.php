<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Services\ReferralService;

final class ReferralController extends Controller
{
    public function __construct(
        Request $request,
        private readonly ReferralService $referrals
    ) {
        parent::__construct($request);
    }

    public function index(): Response
    {
        $user = $this->requireUser();
        $userId = (int) $user['id'];

        return $this->view('dashboard/referrals', [
            'pageTitle' => 'Referrals',
            'user' => $user,
            'stats' => $this->referrals->stats($userId),
            'referrals' => $this->referrals->referrals($userId),
            'commissions' => $this->referrals->commissions($userId),
        ], 'dashboard');
    }
}
