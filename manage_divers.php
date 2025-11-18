<?php
session_start();

header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");
require '../includes/db.php';

// ✅ Ensure only admin can access
if (!isset($_SESSION['admin_id'])) {
    header("Location: login_admin.php");
    exit;
}

// Escape helper
function e($v) { return htmlspecialchars($v, ENT_QUOTES, 'UTF-8'); }

$updated = false;

// ✅ Update Diver Info
if (isset($_POST['update'])) {
    $id = intval($_POST['id']);
    $fullname = $conn->real_escape_string($_POST['fullname']);
    $email = $conn->real_escape_string($_POST['email']);
    $specialty = $conn->real_escape_string($_POST['specialty']);
    $language = $conn->real_escape_string($_POST['language']);
    $level = $conn->real_escape_string($_POST['level']);
    $nationality = $conn->real_escape_string($_POST['nationality']);
    $price = floatval($_POST['price']);
    $status = $conn->real_escape_string($_POST['verification_status']);

    $conn->query("
        UPDATE divers 
        SET fullname='$fullname', email='$email', specialty='$specialty', language='$language',
            level='$level', nationality='$nationality', price='$price', verification_status='$status'
        WHERE id=$id
    ");

    $updated = true;
}

// ✅ Fetch Divers Ordered by Specialty
$res = $conn->query("SELECT * FROM divers ORDER BY specialty ASC");
$divers = $res ? $res->fetch_all(MYSQLI_ASSOC) : [];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Manage Divers | DiveConnect</title>
<script src="https://cdn.tailwindcss.com"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/remixicon/fonts/remixicon.css">
<style>
  .hide-scrollbar::-webkit-scrollbar { display: none; }
  .hide-scrollbar { -ms-overflow-style: none; scrollbar-width: none; }

  @keyframes slideIn { from {transform: translateX(-100%); opacity:0} to{transform:translateX(0);opacity:1} }
  .menu-enter { animation: slideIn 0.3s ease-out; }
</style>
</head>
<body class="flex flex-col min-h-screen bg-gray-100 font-sans">

<!-- HEADER -->
<header class="bg-blue-700 text-white shadow sticky top-0 z-50">
  <div class="container mx-auto flex justify-between items-center p-3 sm:p-4">
    <div class="flex items-center gap-2 sm:gap-3">
      <button id="menuToggle" class="md:hidden p-2 hover:bg-blue-600 rounded-lg transition-colors">
        <i class="ri-menu-line text-2xl"></i>
      </button>
      <img src="../assets/images/GROUP_4_-_DIVE_CONNECT-removebg-preview.png" alt="DiveConnect" class="h-8 sm:h-10">
      <span class="hidden sm:inline text-lg font-semibold">DiveConnect</span>
    </div>
    <button id="logoutBtn" class="bg-red-500 hover:bg-red-600 px-3 sm:px-4 py-2 rounded-lg text-sm font-medium transition-colors shadow-md hover:shadow-lg">
      <i class="ri-logout-box-line mr-1"></i>
      <span class="hidden sm:inline">Logout</span>
      <span class="sm:hidden">Exit</span>
    </button>
    <form id="logoutForm" action="../index.php" method="post" class="hidden"></form>

  </div>
</header>

<!-- Mobile Menu Overlay -->
<div id="menuOverlay" class="fixed inset-0 bg-black bg-opacity-50 z-40 hidden md:hidden backdrop-blur-sm" onclick="closeMenu()"></div>

<div class="container mx-auto grid grid-cols-1 md:grid-cols-12 gap-4 sm:gap-6 mt-4 sm:mt-6 px-3 sm:px-4 pb-6">

  <!-- SIDEBAR -->
  <aside id="sidebar" class="md:col-span-3 bg-white rounded-lg shadow-xl fixed md:sticky top-0 left-0 h-full md:h-screen w-72 md:w-auto transform -translate-x-full md:translate-x-0 transition-transform duration-300 z-50 md:z-auto overflow-y-auto hide-scrollbar">
    <div class="md:hidden flex items-center justify-between p-4 border-b border-gray-200 bg-blue-50">
      <h3 class="text-lg font-bold text-blue-700">Admin Menu</h3>
      <button onclick="closeMenu()" class="p-2 hover:bg-blue-100 rounded-lg transition-colors">
        <i class="ri-close-line text-2xl text-gray-700"></i>
      </button>
    </div>

    <div class="p-4 sm:p-6">
      <h3 class="hidden md:block text-lg font-semibold text-blue-700 mb-4">Admin Menu</h3>
      <nav class="space-y-1.5 sm:space-y-2">
        <a href="index.php" class="flex items-center gap-3 px-3 sm:px-4 py-3 rounded-lg hover:bg-blue-50"><i class="ri-home-4-line text-xl"></i><span>Home</span></a>
        <a href="admin_dashboard.php" class="flex items-center gap-3 px-3 sm:px-4 py-3 rounded-lg hover:bg-blue-50"><i class="ri-dashboard-line text-xl"></i><span>Dashboard</span></a>
        <a href="manage_admins.php" class="flex items-center gap-3 px-3 sm:px-4 py-3 rounded-lg hover:bg-blue-50"><i class="ri-user-settings-line text-xl"></i><span>Manage Admins</span></a>
        <a href="manage_divers.php" class="flex items-center gap-3 px-3 sm:px-4 py-3 rounded-lg bg-blue-100 text-blue-700 font-semibold shadow-sm"><i class="ri-user-line text-xl"></i><span>Manage Master Divers</span></a>
        <a href="verify_divers.php" class="flex items-center gap-3 px-3 sm:px-4 py-3 rounded-lg hover:bg-blue-50"><i class="ri-shield-check-line text-xl"></i><span>Verify Master Divers</span></a>
        <a href="manage_bookings.php" class="flex items-center gap-3 px-3 sm:px-4 py-3 rounded-lg hover:bg-blue-50"><i class="ri-calendar-check-line text-xl"></i><span>Bookings</span></a>
        <a href="payments.php" class="flex items-center gap-3 px-3 sm:px-4 py-3 rounded-lg hover:bg-blue-50"><i class="ri-bank-card-line text-xl"></i><span>Payments</span></a>
        <a href="manage_destinations.php" class="flex items-center gap-3 px-3 sm:px-4 py-3 rounded-lg hover:bg-blue-50 transition-colors">
          <i class="ri-map-pin-line text-xl"></i>
          <span>Destinations</span>
        </a>
      </nav>
    </div>
  </aside>

  <!-- MAIN CONTENT -->
  <main class="md:col-span-9">
    <div class="bg-white rounded-lg shadow p-4 sm:p-6 overflow-x-auto">
      <h2 class="text-xl font-semibold text-blue-700 mb-4">🧍‍♂️Master Divers Summary</h2>

      <?php if ($divers): ?>
      <div class="overflow-x-auto hide-scrollbar">
        <table class="min-w-[900px] text-sm border border-gray-200 table-auto">
          <thead class="bg-blue-50 text-blue-700">
            <tr>
              <th class="border px-3 py-2 text-center">ID</th>
              <th class="border px-3 py-2 text-left">Name</th>
              <th class="border px-3 py-2 text-left">Email</th>
              <th class="border px-3 py-2 text-center">Specialty</th>
              <th class="border px-3 py-2 text-center">Status</th>
              <th class="border px-3 py-2 text-center">Action</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($divers as $d): ?>
            <tr class="hover:bg-gray-50">
              <td class="border px-2 py-1 text-center"><?= e($d['id']) ?></td>
              <td class="border px-2 py-1"><?= e($d['fullname']) ?></td>
              <td class="border px-2 py-1"><?= e($d['email']) ?></td>
              <td class="border px-2 py-1 text-center"><?= e($d['specialty']) ?></td>
              <td class="border px-2 py-1 text-center">
                <span class="px-2 py-1 rounded text-xs font-medium
                <?= ($d['verification_status']=='verified')?'bg-green-100 text-green-700':
                   (($d['verification_status']=='rejected')?'bg-red-100 text-red-700':'bg-yellow-100 text-yellow-700') ?>">
                  <?= ucfirst($d['verification_status']) ?>
                </span>
              </td>
              <td class="border px-2 py-1 text-center">
                <button type="button"
                        class="bg-blue-600 hover:bg-blue-700 text-white px-3 py-1 rounded text-xs transition"
                        onclick="openModal(<?= e($d['id']) ?>)">
                  View Details
                </button>
              </td>
            </tr>

            <!-- MODAL -->
            <div id="modal-<?= e($d['id']) ?>" class="hidden fixed inset-0 bg-black bg-opacity-50 flex justify-center items-center z-50">
              <div class="bg-white rounded-lg shadow-lg w-full max-w-md p-6 relative overflow-y-auto max-h-[90vh]">
                <h3 class="text-lg font-semibold mb-4 text-blue-700">Edit Diver Details</h3>
                <form method="POST" class="space-y-3">
                  <input type="hidden" name="id" value="<?= e($d['id']) ?>">
                  <input name="fullname" value="<?= e($d['fullname']) ?>" placeholder="Full Name" class="border rounded w-full p-2">
                  <input name="email" value="<?= e($d['email']) ?>" placeholder="Email" class="border rounded w-full p-2">
                  <input name="specialty" value="<?= e($d['specialty']) ?>" placeholder="Specialty" class="border rounded w-full p-2">
                  <div class="grid grid-cols-2 gap-2">
                    <input name="language" value="<?= e($d['language']) ?>" placeholder="Language" class="border rounded w-full p-2">
                    <input name="level" value="<?= e($d['level']) ?>" placeholder="Level" class="border rounded w-full p-2">
                  </div>
                  <div class="grid grid-cols-2 gap-2">
                    <input name="nationality" value="<?= e($d['nationality']) ?>" placeholder="Nationality" class="border rounded w-full p-2">
                    <input type="number" step="0.01" name="price" value="<?= e($d['price']) ?>" placeholder="Price" class="border rounded w-full p-2">
                  </div>
                  <select name="verification_status" class="border rounded w-full p-2">
                    <option value="pending" <?= $d['verification_status']=='pending'?'selected':'' ?>>Pending</option>
                    <option value="verified" <?= $d['verification_status']=='verified'?'selected':'' ?>>Verified</option>
                    <option value="rejected" <?= $d['verification_status']=='rejected'?'selected':'' ?>>Rejected</option>
                    <option value="approved" <?= $d['verification_status']=='approved'?'selected':'' ?>>Approved</option>
                  </select>
                  <div class="flex justify-end gap-2 mt-2">
                    <button type="button" onclick="closeModal(<?= e($d['id']) ?>)" class="px-3 py-1 bg-gray-200 rounded hover:bg-gray-300 text-sm">Cancel</button>
                    <button name="update" class="px-3 py-1 bg-blue-600 text-white rounded hover:bg-blue-700 text-sm">Save Changes</button>
                  </div>
                </form>
                <button class="absolute top-2 right-3 text-gray-500 hover:text-gray-700 text-xl" onclick="closeModal(<?= e($d['id']) ?>)">&times;</button>
              </div>
            </div>
            <!-- END MODAL -->

            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php else: ?>
        <p class="text-gray-600">No divers found in the database.</p>
      <?php endif; ?>
    </div>
  </main>
</div>

<script>
const menuToggle = document.getElementById('menuToggle');
const sidebar = document.getElementById('sidebar');
const menuOverlay = document.getElementById('menuOverlay');

menuToggle.addEventListener('click', ()=>{ sidebar.classList.remove('-translate-x-full'); sidebar.classList.add('menu-enter'); menuOverlay.classList.remove('hidden'); document.body.style.overflow='hidden'; });
function closeMenu(){ sidebar.classList.add('-translate-x-full'); menuOverlay.classList.add('hidden'); document.body.style.overflow=''; }

function openModal(id){ document.getElementById('modal-'+id).classList.remove('hidden'); }
function closeModal(id){ document.getElementById('modal-'+id).classList.add('hidden'); }

window.addEventListener('resize', ()=>{ if(window.innerWidth >= 768) closeMenu(); });

<?php if($updated): ?>
Swal.fire({title:'✅ Updated Successfully', text:'Diver information saved!', icon:'success', confirmButtonColor:'#2563eb'});
<?php endif; ?>
</script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
document.getElementById('logoutBtn').addEventListener('click', function(e){
    e.preventDefault();
    Swal.fire({
        title: 'Are you sure?',
        text: "You will be logged out.",
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#d33',
        cancelButtonColor: '#3085d6',
        confirmButtonText: 'Yes, logout',
        cancelButtonText: 'Cancel'
    }).then((result) => {
        if (result.isConfirmed) {
            document.getElementById('logoutForm').submit();
        }
    });
});
</script>

</body>
</html>
