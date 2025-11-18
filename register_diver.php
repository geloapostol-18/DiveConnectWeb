<?php
include '../includes/db.php';

// ✅ Fetch Admin GCash QR Code and Amount
$qrResult = $conn->query("SELECT gcash_qr, gcash_amount FROM admins LIMIT 1");
if ($qrResult && $qrResult->num_rows > 0) {
    $adminData = $qrResult->fetch_assoc();
    $adminQR = $adminData['gcash_qr'];
    $adminAmount = $adminData['gcash_amount'];
} else {
    $adminQR = null;
    $adminAmount = null;
}

$showSuccessModal = false; // ✅ Flag to show SweetAlert after registration
$showDuplicateModal = false; // ✅ Flag for duplicate email alert

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    // sanitize minimal - expand as needed
    $fullname       = trim($_POST['fullname']);
    $email          = trim($_POST['email']);
    $raw_password   = $_POST['password'];
    $confirm_password = $_POST['confirm_password']; 
    $whatsapp_number = trim($_POST['whatsapp_number']);
    if (!preg_match('/^09\d{9}$/', $whatsapp_number)) {
        die("<script>Swal.fire({
            title:'Invalid WhatsApp Number',
            text:'Please enter a valid 11-digit number starting with 09 (e.g. 09604686043).',
            icon:'error'
        });</script>");
    }

    // server-side password length enforcement
    if (strlen($raw_password) < 8) {
        die("<script>Swal.fire({title:'Password too short', text:'Password must be at least 8 characters.', icon:'error'});</script>");
    }
      if ($raw_password !== $confirm_password) {
        die("<script>Swal.fire({title:'Passwords do not match', text:'Please ensure both password fields match.', icon:'error'});</script>");
    }

    $password       = password_hash($raw_password, PASSWORD_DEFAULT);

    // Professional organization + ID (new)
    $pro_org        = isset($_POST['pro_org']) ? trim($_POST['pro_org']) : '';
    $pro_org_other  = isset($_POST['pro_org_other']) ? trim($_POST['pro_org_other']) : '';
    if ($pro_org === 'Other' && !empty($pro_org_other)) {
        $pro_org = $pro_org_other;
    }

    $pro_diver_id   = trim($_POST['pro_diver_id']);

    $experience     = $_POST['experience'];
    $specialty      = $_POST['specialty'];
    $dives_completed= $_POST['dives_completed'];
    $levels         = isset($_POST['level']) ? implode(", ", $_POST['level']) : "";

    // if Level Other text provided, append it
    if (!empty($_POST['level_other'])) {
        $levels = trim($levels . (empty($levels) ? "" : ", ") . $_POST['level_other']);
    }

    $nationality    = $_POST['nationality'];
    if ($nationality === 'Other' && !empty($_POST['nationality_other'])) {
        $nationality = trim($_POST['nationality_other']);
    }

    $language       = $_POST['language'];

    // signature (base64) will be handled below
    $signature_data = isset($_POST['signature_data']) ? $_POST['signature_data'] : '';

    // ✅ Check if email already exists
    $checkEmail = $conn->prepare("SELECT email FROM divers WHERE email = ?");
    $checkEmail->bind_param("s", $email);
    $checkEmail->execute();
    $checkEmail->store_result();

    if ($checkEmail->num_rows > 0) {
        $showDuplicateModal = true; // ✅ Trigger SweetAlert for duplicate email
    } else {
        // ✅ Upload directory relative to this file (admin/uploads)
        $targetDir = __DIR__ . "/uploads/";

        if (!is_dir($targetDir)) {
            mkdir($targetDir, 0777, true);
        }

        $timestamp = time();

        // handle files - ensure index exists in $_FILES before using
        $profilePicName = isset($_FILES['profile_pic']['name']) && $_FILES['profile_pic']['name'] !== ''
            ? $timestamp . '_profile_' . basename($_FILES['profile_pic']['name']) : null;

        $validIdName    = isset($_FILES['valid_id']['name']) && $_FILES['valid_id']['name'] !== ''
            ? $timestamp . '_masterid_' . basename($_FILES['valid_id']['name']) : null;

        $qrCodeName     = isset($_FILES['qr_code']['name']) && $_FILES['qr_code']['name'] !== ''
            ? $timestamp . '_qr_' . basename($_FILES['qr_code']['name']) : null;

        $receiptName    = isset($_FILES['gcash_receipt']['name']) && $_FILES['gcash_receipt']['name'] !== ''
            ? $timestamp . '_receipt_' . basename($_FILES['gcash_receipt']['name']) : null;

        $tinName        = isset($_FILES['tin_id']['name']) && $_FILES['tin_id']['name'] !== ''
            ? $timestamp . '_tin_' . basename($_FILES['tin_id']['name']) : null;

        // paths
        $profilePicPath = $profilePicName ? $targetDir . $profilePicName : null;
        $validIdPath    = $validIdName ? $targetDir . $validIdName : null;
        $qrCodePath     = $qrCodeName ? $targetDir . $qrCodeName : null;
        $receiptPath    = $receiptName ? $targetDir . $receiptName : null;
        $tinPath        = $tinName ? $targetDir . $tinName : null;

        // move files, but require mandatory uploads (profile_pic, valid_id, qr_code, gcash_receipt, tin_id)
        $requiredUploadsOK = true;
        $uploadErrors = [];

        // helper to move file and update ok flag
        $moveFile = function($fileKey, $destPath) use (&$requiredUploadsOK, &$uploadErrors) {
            if (!isset($_FILES[$fileKey]) || $_FILES[$fileKey]['name'] == '') {
                $requiredUploadsOK = false;
                $uploadErrors[] = "$fileKey not uploaded.";
                return false;
            }
            if (!move_uploaded_file($_FILES[$fileKey]['tmp_name'], $destPath)) {
                $requiredUploadsOK = false;
                $uploadErrors[] = "Failed to move {$fileKey}.";
                return false;
            }
            return true;
        };

        // move required files
        if ($profilePicName) $moveFile('profile_pic', $profilePicPath);
        if ($validIdName)    $moveFile('valid_id', $validIdPath);
        if ($qrCodeName)     $moveFile('qr_code', $qrCodePath);
        if ($receiptName)    $moveFile('gcash_receipt', $receiptPath);
        if ($tinName)        $moveFile('tin_id', $tinPath);

        // handle signature: if signature_data present, decode and write PNG
        $signatureFileName = null;
        if (!empty($signature_data)) {
            // expected format: data:image/png;base64,xxxxx
            if (preg_match('/^data:image\/(\w+);base64,/', $signature_data, $type)) {
                $data = substr($signature_data, strpos($signature_data, ',') + 1);
                $data = base64_decode($data);
                if ($data === false) {
                    $requiredUploadsOK = false;
                    $uploadErrors[] = "Invalid signature data.";
                } else {
                    $ext = $type[1] === 'jpeg' ? 'jpg' : $type[1];
                    $signatureFileName = $timestamp . '_signature.' . $ext;
                    $signaturePath = $targetDir . $signatureFileName;
                    if (file_put_contents($signaturePath, $data) === false) {
                        $requiredUploadsOK = false;
                        $uploadErrors[] = "Failed to save signature file.";
                    }
                }
            } else {
                $requiredUploadsOK = false;
                $uploadErrors[] = "Invalid signature format.";
            }
        } else {
            $requiredUploadsOK = false;
            $uploadErrors[] = "Signature is required.";
        }

        if ($requiredUploadsOK) {
            // INSERT - note we added pro_org, tin_id, signature columns (DB must have these)
            $sql = "INSERT INTO divers 
            (fullname, email, whatsapp_number, password, pro_org, pro_diver_id, experience, specialty, dives_completed, profile_pic, valid_id, qr_code, gcash_receipt, tin_id, signature, level, nationality, language, verification_status) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending')";
            $stmt = $conn->prepare($sql);
            if (!$stmt) {
                die("Prepare failed: " . $conn->error);
            }
            $stmt->bind_param(
                "ssssssisssssssssss",
                $fullname, $email, $whatsapp_number, $password, $pro_org, $pro_diver_id,
                $experience, $specialty, $dives_completed, $profilePicName, $validIdName,
                $qrCodeName, $receiptName, $tinName, $signatureFileName, $levels,
                $nationality, $language
            );


            if ($stmt->execute()) {
                $showSuccessModal = true; // ✅ Trigger SweetAlert
            } else {
                echo "Error: " . $stmt->error;
            }
        } else {
            // show upload errors
            $errText = implode(" ", $uploadErrors);
            echo "<div style='color:red;padding:10px;'>File upload error: " . htmlspecialchars($errText) . "</div>";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Register Diver</title>
<script src="https://cdn.tailwindcss.com"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<style>
    /* make terms checkbox green when checked */
    #termsCheckbox:checked + label span { color: green; }
    .signature-pad { border: 1px solid #ddd; border-radius: 8px; }
</style>
</head>
<body class="bg-cover bg-center min-h-screen flex items-center justify-center" style="background-image: url('../assets/images/dive background.jpg');">
<div class="bg-white/90 rounded-2xl shadow-xl w-full max-w-md h-[95vh] flex flex-col overflow-hidden">
    <!-- Header -->
    <div class="p-4 border-b flex items-center justify-between">
        <a href="../index.php" class="text-blue-600 hover:text-blue-800 font-semibold"> ← Back to Dashboard </a>
    </div>
    <h2 class="text-2xl font-bold text-center text-gray-800 mb-6">Create an Account as Master Diver</h2>
    
    <!-- Scrollable Form -->
    <div class="flex-1 overflow-y-auto p-6 space-y-4">
        <form method="POST" enctype="multipart/form-data" class="space-y-4" id="regForm">

            <!-- ✅ SHOW ADMIN GCash QR HERE -->
            <?php if (!empty($adminQR)): ?>
                <div class="text-center mb-4">
                    <p class="text-gray-700 font-medium">📱 Scan this GCash QR to pay your registration fee:</p>
                    <img src="../<?= htmlspecialchars($adminQR) ?>" 
                        alt="Admin GCash QR" 
                        class="mx-auto mt-2 w-56 h-auto rounded-lg shadow-md border">
                    <?php if (!empty($adminAmount)): ?>
                        <p class="mt-3 text-lg font-semibold text-green-700">
                            💰 Registration Fee: ₱<?= number_format($adminAmount, 2) ?>
                        </p>
                    <?php else: ?>
                        <p class="mt-3 text-gray-600 italic">Admin has not set an amount yet.</p>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <p class="text-red-500 text-center font-medium mb-4">⚠️ No GCash QR uploaded by Admin yet.</p>
            <?php endif; ?>

            <div>
                <label class="block text-sm font-medium text-gray-700">Upload Payment Receipt Screenshot</label>
                <input type="file" name="gcash_receipt" accept="image/*" required class="w-full mt-1">
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700">Full Name</label>
                <input type="text" name="fullname" required class="w-full mt-1 px-4 py-2 border rounded-lg focus:ring-2 focus:ring-blue-500">
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700">Email</label>
                <input type="email" name="email" required class="w-full mt-1 px-4 py-2 border rounded-lg focus:ring-2 focus:ring-blue-500">
            </div>
            <div>
            <label class="block text-sm font-medium text-gray-700">WhatsApp Number</label>
            <input type="tel" name="whatsapp_number" id="whatsapp_number"
                    pattern="^09\d{9}$"
                    placeholder="e.g. 09604686043"
                    maxlength="11"
                    minlength="11"
                    required
                    class="w-full mt-1 px-4 py-2 border rounded-lg focus:ring-2 focus:ring-blue-500">
            <p class="text-xs text-gray-500 mt-1">Format: must start with 09 and be 11 digits long (e.g. 09604686043)</p>

            </div>


            <div>
                <label class="block text-sm font-medium text-gray-700">Password (min 8 chars)</label>
                <input type="password" name="password" id="passwordInput" minlength="8" required class="w-full mt-1 px-4 py-2 border rounded-lg focus:ring-2 focus:ring-blue-500">
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700">Confirm Password</label>
                <input type="password" name="confirm_password" id="confirmPasswordInput" minlength="8" required class="w-full mt-1 px-4 py-2 border rounded-lg focus:ring-2 focus:ring-blue-500">
            </div>

            <!-- Professional Organization + ID -->
            <div>
                <label class="block text-sm font-medium text-gray-700">Certifying Agency</label>
                <select name="pro_org" id="proOrg" class="w-full mt-1 px-4 py-2 border rounded-lg focus:ring-2 focus:ring-blue-500">
                    <option value="">Select Organization</option>
                    <option value="PADI">PADI</option>
                    <option value="NAUI">NAUI</option>
                    <option value="SSI">SSI</option>
                    <option value="CMAS">CMAS</option>
                    <option value="Other">Other</option>
                </select>
                <input type="text" name="pro_org_other" id="proOrgOther" placeholder="Type other organization" class="w-full mt-2 px-4 py-2 border rounded-lg hidden">
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700">Diver ID</label>
                <input type="text" name="pro_diver_id" required class="w-full mt-1 px-4 py-2 border rounded-lg focus:ring-2 focus:ring-blue-500">
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700">Years of Experience</label>
                <input type="number" name="experience" min="0" required class="w-full mt-1 px-4 py-2 border rounded-lg focus:ring-2 focus:ring-blue-500">
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700">Specialty / Interest</label>
                <input type="text" name="specialty" required class="w-full mt-1 px-4 py-2 border rounded-lg focus:ring-2 focus:ring-blue-500">
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700">Dives Completed</label>
                <input type="number" name="dives_completed" min="0" required class="w-full mt-1 px-4 py-2 border rounded-lg focus:ring-2 focus:ring-blue-500">
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Certification Level:</label>
                <div class="flex flex-col space-y-1 ml-2">
                    <!--<label class="inline-flex items-center"><input type="checkbox" name="level[]" value="Open Water" class="mr-2"> Open Water</label>-->
                    <!--<label class="inline-flex items-center"><input type="checkbox" name="level[]" value="Advance" class="mr-2"> Advance</label>-->
                    <!--<label class="inline-flex items-center"><input type="checkbox" name="level[]" value="Rescue" class="mr-2"> Rescue</label>-->
                    <label class="inline-flex items-center"><input type="checkbox" name="level[]" value="Master Scuba Diver (MSD)" class="mr-2"> Master Scuba Diver (MSD)</label>
                    <label class="inline-flex items-center"><input type="checkbox" name="level[]" value="Other" id="levelOtherCheckbox" class="mr-2"> Other</label>
                    <input type="text" name="level_other" id="levelOtherInput" placeholder="Specify other level" class="w-full mt-2 px-4 py-2 border rounded-lg hidden">
                </div>
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700">Nationality</label>
                <select name="nationality" id="nationality" required class="w-full mt-1 px-4 py-2 border rounded-lg focus:ring-2 focus:ring-blue-500">
                    <option value="">Select Nationality</option>
                    <option value="Filipino">Filipino</option>
                    <option value="American">American</option>
                    <option value="British">British</option>
                    <option value="Canadian">Canadian</option>
                    <option value="Australian">Australian</option>
                    <option value="Other">Other</option>
                </select>
                <input type="text" name="nationality_other" id="nationalityOther" placeholder="Specify nationality" class="w-full mt-2 px-4 py-2 border rounded-lg hidden">
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700">Language</label>
                <select name="language" required class="w-full mt-1 px-4 py-2 border rounded-lg focus:ring-2 focus:ring-blue-500">
                    <option value="">Select Language</option>
                    <option value="English">English</option>
                    <option value="Tagalog">Tagalog</option>
                    <option value="Spanish">Spanish</option>
                    <option value="French">French</option>
                    <option value="German">German</option>
                    <option value="Chinese">Chinese</option>
                    <option value="Japanese">Japanese</option>
                    <option value="Korean">Korean</option>
                    <option value="Arabic">Arabic</option>
                    <option value="Other">Other</option>
                </select>
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700">Profile Picture</label>
                <input type="file" name="profile_pic" accept="image/*" capture="user" required class="w-full mt-1">
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700">MasterDiver's ID</label>
                <input type="file" name="valid_id" accept="image/*,application/pdf" capture="environment" required class="w-full mt-1">
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700">GCash QR Code (Please crop to ACTUAL SIZE)</label>
                <input type="file" name="qr_code" accept="image/*" required class="w-full mt-1">
            </div>

            <!-- TIN upload -->
            <div style>
                <label class="block text-sm font-medium text-gray-700">Upload TIN (ID or Document)</label>
                <input type="file" name="tin_id" accept="image/*,application/pdf" required class="w-full mt-1">
            </div>

            <!-- Signature pad -->
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Signature (draw below)</label>
                <div class="signature-pad p-2">
                    <canvas id="sigCanvas" width="500" height="150" class="w-full"></canvas>
                    <div class="flex gap-2 mt-2">
                        <button type="button" id="clearSig" class="px-3 py-1 bg-gray-200 rounded">Clear</button>
                        <button type="button" id="saveSig" class="px-3 py-1 bg-blue-600 text-white rounded">Save Signature</button>
                        <span id="sigSavedMsg" class="text-sm text-green-600 hidden">Saved</span>
                    </div>
                </div>
                <!-- hidden input to submit base64 -->
                <input type="hidden" name="signature_data" id="signature_data">
            </div>

            <button type="submit" id="submitBtn" disabled
              class="w-full py-3 bg-blue-400 text-white font-semibold rounded-lg shadow-lg transition cursor-not-allowed">
              Register Diver
            </button>

            <div class="mt-2">
                <label class="inline-flex items-start">
                    <input type="checkbox" id="termsCheckbox" name="termsCheckbox" disabled class="mt-1 mr-2">
                    <span class="text-sm text-gray-700">
                        I have read and agree to the 
                        <a href="#!" id="openModal" class="text-blue-600 underline">Terms and Conditions</a>.
                    </span>
                </label>
            </div>

            <div id="termsModal" class="fixed inset-0 bg-black bg-opacity-50 hidden items-center justify-center z-50">
                <div class="bg-white w-[90%] md:w-[700px] max-h-[80vh] rounded-2xl shadow-2xl p-6 overflow-y-auto">
                    <h2 class="text-2xl font-bold text-gray-800 mb-4">DIVE CONNECT — Terms and Conditions</h2>

                    <div class="text-gray-600 text-sm leading-relaxed space-y-3">

                        <p><strong>1. Eligibility Requirements</strong><br>
                        1.1. Applicants must be certified Master Divers or Dive Instructors from recognized agencies (PADI, SSI, CMAS, NAUI, etc.).<br>
                        1.2. Applicants must upload valid and clear certification IDs and supporting documents.<br>
                        1.3. Any falsified, edited, or invalid documents will result in immediate rejection or permanent account ban.</p>

                        <hr>

                        <p><strong>2. Verification Process</strong><br>
                        2.1. All Master Diver accounts undergo manual verification by the admin.<br>
                        2.2. The admin reserves the right to:<br>
                        • Check license validity through official agency portals;<br>
                        • Approve, reject, or request additional documents if needed.<br>
                        2.3. Verification is not automatic and processing time may vary depending on document completeness.</p>

                        <hr>

                        <p><strong>3. Subscription Fee</strong><br>
                        3.1. Master Divers are required to pay a ₱400 subscription fee to activate their account and appear on the platform.<br>
                        3.2. The subscription fee is non-refundable, including cases where applications are rejected due to invalid credentials.<br>
                        3.3. No bookings will be allowed if the subscription is unpaid or expired.</p>

                        <hr>

                        <p><strong>4. Schedule & Availability Management</strong><br>
                        4.1. Master Divers are responsible for accurately setting their:<br>
                        • Available dates<br>
                        • Available time slots<br>
                        • Maximum diver capacity<br>
                        • Dive rate<br>
                        4.2. Errors in schedules or double-booking caused by incorrect settings are the responsibility of the Master Diver.<br>
                        4.3. Booking requests must be accepted or declined promptly to avoid cancellations or conflicts.</p>

                        <hr>

                        <p><strong>5. Payment & Transaction Rules</strong><br>
                        5.1. DiveConnect currently supports only:<br>
                        • GCash payment using your uploaded QR code, and<br>
                        • In-person (cash) payment<br>
                        5.2. Master Divers must upload a verified and active GCash QR code for bookings.<br>
                        5.3. DiveConnect is not responsible for payment disputes between Divers and Master Divers (including delays, errors, or failed transfers).</p>

                        <hr>

                        <p><strong>6. Liability & Safety Responsibilities</strong><br>
                        6.1. The Master Diver is fully responsible for diver safety during the entire session.<br>
                        6.2. Any accidents, injuries, misconduct, or equipment damage are the sole liability of the Master Diver.<br>
                        6.3. Master Divers must follow all local diving safety laws, marine protection rules, and industry standards in Mabini, Batangas.</p>

                        <hr>

                        <p><strong>7. Professional Conduct</strong><br>
                        7.1. The following are strictly prohibited:<br>
                        • Overcharging beyond the rate displayed in the system<br>
                        • Providing training or certification without proper licensing<br>
                        • Posting misleading information<br>
                        • Unprofessional or unsafe behavior<br>
                        7.2. Repeated complaints from divers may lead to:<br>
                        • Account suspension<br>
                        • Removal from the platform<br>
                        • Permanent banning</p>

                        <hr>

                        <p><strong>8. Booking Policies</strong><br>
                        8.1. When a booking is confirmed, the Master Diver must:<br>
                        • Arrive on time<br>
                        • Provide rental gear if offered<br>
                        • Notify divers immediately if changes are required<br>
                        8.2. Sessions may be cancelled due to:<br>
                        • Bad weather<br>
                        • Unsafe sea or tide conditions<br>
                        • Health or safety concerns<br>
                        8.3. Divers may cancel bookings under the 24-hour cancellation policy enforced by the platform.</p>

                        <hr>

                        <p><strong>9. Gear Rental Policy</strong><br>
                        9.1. If offering rental gear, Master Divers must ensure:<br>
                        • Accurate item descriptions<br>
                        • Clear pricing<br>
                        • Clean, safe, and functioning equipment<br>
                        9.2. The Master Diver is liable for any gear-related issues that affect diver safety.</p>

                        <hr>

                        <p><strong>10. Account Security & Data Privacy</strong><br>
                        10.1. Master Divers are responsible for securing their login credentials.<br>
                        10.2. Sharing accounts or passwords is strictly prohibited.<br>
                        10.3. Any unauthorized activity using your account will be considered your responsibility.</p>

                        <hr>

                        <p><strong>11. Account Suspension & Termination</strong><br>
                        DiveConnect may suspend or terminate your account if:<br>
                        • Documents are fake or altered<br>
                        • You violate safety standards<br>
                        • You demonstrate unprofessional behavior<br>
                        • You repeatedly cancel bookings without valid reason<br>
                        • You engage in unethical or unsafe diving practices</p>

                        <hr>

                        <p><strong>12. Acceptance of Terms</strong><br>
                        By registering as a Master Diver, you confirm that:<br>
                        • You have read and understood these Terms and Conditions<br>
                        • You agree to comply with all platform rules<br>
                        • You accept the verification process and subscription fee<br>
                        • You take full responsibility for the services you provide</p>

                    </div>

                    <div class="mt-6 flex justify-end gap-3">
                        <button id="acceptTermsBtn" class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-lg transition">I Agree</button>
                    </div>
                </div>
            </div>


        </form>
    </div>
</div>

<!-- ✅ SweetAlert for Success -->
<?php if ($showSuccessModal): ?>
<script>
Swal.fire({
  title: "Registration Successful!",
  text: "Your application has been submitted and is pending admin verification.",
  icon: "success",
  confirmButtonColor: "#3085d6",
  confirmButtonText: "OK"
}).then(() => {
  window.location.href = "../index.php";
});
</script>
<?php endif; ?>

<!-- ✅ SweetAlert for Duplicate Email -->
<?php if ($showDuplicateModal): ?>
<script>
Swal.fire({
  title: "Duplicate Email Detected!",
  text: "This email is already registered. Please use a different one.",
  icon: "error",
  confirmButtonColor: "#d33",
  confirmButtonText: "OK"
});
</script>
<?php endif; ?>

</body>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const openModalBtn = document.getElementById('openModal');
    const termsModal = document.getElementById('termsModal');
    const acceptTermsBtn = document.getElementById('acceptTermsBtn');
    const termsCheckbox = document.getElementById('termsCheckbox');
    const submitBtn = document.getElementById('submitBtn');
    const pw = document.getElementById('passwordInput');
    const confirmPw = document.getElementById('confirmPasswordInput');

    openModalBtn.addEventListener('click', function(e){ 
        e.preventDefault(); 
        termsModal.classList.remove('hidden'); 
        termsModal.classList.add('flex'); 
    });
    
    acceptTermsBtn.addEventListener('click', function(){
        termsModal.classList.add('hidden'); 
        termsModal.classList.remove('flex');
        termsCheckbox.disabled = false;
    });

    termsCheckbox.addEventListener('change', updateSubmitState);

    // pro_org other
    const proOrg = document.getElementById('proOrg');
    const proOrgOther = document.getElementById('proOrgOther');
    proOrg.addEventListener('change', function(){
        if (this.value === 'Other') proOrgOther.classList.remove('hidden'); 
        else proOrgOther.classList.add('hidden');
    });

    // nationality other
    const nationality = document.getElementById('nationality');
    const nationalityOther = document.getElementById('nationalityOther');
    nationality.addEventListener('change', function(){
        if (this.value === 'Other') nationalityOther.classList.remove('hidden'); 
        else nationalityOther.classList.add('hidden');
    });

    // level other
    const levelOtherCheckbox = document.getElementById('levelOtherCheckbox');
    const levelOtherInput = document.getElementById('levelOtherInput');
    levelOtherCheckbox.addEventListener('change', function(){
        if (this.checked) levelOtherInput.classList.remove('hidden'); 
        else levelOtherInput.classList.add('hidden');
    });

    // signature pad logic
    const canvas = document.getElementById('sigCanvas');
    const ctx = canvas.getContext('2d');
    let drawing = false;
    let lastPos = {x:0,y:0};

    function getPos(e){
        const rect = canvas.getBoundingClientRect();
        if (e.touches) {
            return { x: e.touches[0].clientX - rect.left, y: e.touches[0].clientY - rect.top };
        }
        return { x: e.clientX - rect.left, y: e.clientY - rect.top };
    }
    
    function drawLine(from, to){
        ctx.beginPath();
        ctx.moveTo(from.x, from.y);
        ctx.lineTo(to.x, to.y);
        ctx.strokeStyle = "#111";
        ctx.lineWidth = 2;
        ctx.lineCap = "round";
        ctx.stroke();
        ctx.closePath();
    }

    canvas.addEventListener('mousedown', function(e){ drawing = true; lastPos = getPos(e); });
    canvas.addEventListener('mousemove', function(e){ 
        if (!drawing) return; 
        const pos = getPos(e); 
        drawLine(lastPos, pos); 
        lastPos = pos; 
    });
    canvas.addEventListener('mouseup', function(){ drawing = false; });
    canvas.addEventListener('mouseout', function(){ drawing = false; });
    canvas.addEventListener('touchstart', function(e){ 
        e.preventDefault(); 
        drawing = true; 
        lastPos = getPos(e); 
    });
    canvas.addEventListener('touchmove', function(e){ 
        e.preventDefault(); 
        if (!drawing) return; 
        const pos = getPos(e); 
        drawLine(lastPos, pos); 
        lastPos = pos; 
    });
    canvas.addEventListener('touchend', function(e){ 
        e.preventDefault(); 
        drawing = false; 
    });

    document.getElementById('clearSig').addEventListener('click', function(){
        ctx.clearRect(0, 0, canvas.width, canvas.height);
        document.getElementById('signature_data').value = '';
        document.getElementById('sigSavedMsg').classList.add('hidden');
        updateSubmitState();
    });

    document.getElementById('saveSig').addEventListener('click', function(){
        const dataURL = canvas.toDataURL('image/png');
        document.getElementById('signature_data').value = dataURL;
        document.getElementById('sigSavedMsg').classList.remove('hidden');
        updateSubmitState();
    });

    // Password validation
    pw.addEventListener('input', function(){
        if (pw.value.length < 8) {
            pw.setCustomValidity('Password must be at least 8 characters.');
        } else {
            pw.setCustomValidity('');
            // Re-check confirm password match if confirmPw has value
            if (confirmPw.value && pw.value !== confirmPw.value) {
                confirmPw.setCustomValidity('Passwords do not match.');
            } else if (confirmPw.value) {
                confirmPw.setCustomValidity('');
            }
        }
    });

    // Confirm password validation
    confirmPw.addEventListener('input', function(){
        if (pw.value !== confirmPw.value) {
            confirmPw.setCustomValidity('Passwords do not match.');
        } else {
            confirmPw.setCustomValidity('');
        }
    });

    function updateSubmitState(){
        const hasSig = (document.getElementById('signature_data').value || '') !== '';
        const termsChecked = termsCheckbox.checked;
        if (hasSig && termsChecked) {
            submitBtn.disabled = false;
            submitBtn.classList.remove('cursor-not-allowed', 'bg-blue-400');
            submitBtn.classList.add('bg-blue-600');
        } else {
            submitBtn.disabled = true;
            submitBtn.classList.add('cursor-not-allowed', 'bg-blue-400');
            submitBtn.classList.remove('bg-blue-600');
        }
    }

    updateSubmitState();

    // prevent accidental form submit if requirements not met
    document.getElementById('regForm').addEventListener('submit', function(e){
        if (submitBtn.disabled) {
            e.preventDefault();
            Swal.fire({
                icon:'warning', 
                title:'Complete requirements', 
                text:'Please sign, accept terms, and ensure password is at least 8 characters.'
            });
        }
    });
});
</script>
<script src="../assets/js/scripts.js"></script>  
<script src="../assets/js/terms.js"></script>
</html>
