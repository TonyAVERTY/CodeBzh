<?php
/**
 * CodeBzh — API Statistiques dashboard admin
 * Réservé aux administrateurs (developer + marketing)
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/config.php';
require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/helpers.php';

header('Content-Type: application/json; charset=utf-8');
requireRole(['developer', 'marketing']);
requireSameOrigin();

$pdo = db();

// ── Total clients ──────────────────────────────────────────────────────────────
$totalClientsStmt = $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'client'");
$totalClients     = (int)$totalClientsStmt->fetchColumn();

$newClientsMStmt = $pdo->query("
    SELECT COUNT(*) FROM users
    WHERE role = 'client'
      AND MONTH(created_at) = MONTH(NOW())
      AND YEAR(created_at)  = YEAR(NOW())
");
$newClientsMonth = (int)$newClientsMStmt->fetchColumn();

// ── Projets ────────────────────────────────────────────────────────────────────
$totalProjectsStmt = $pdo->query("SELECT COUNT(*) FROM projects");
$totalProjects     = (int)$totalProjectsStmt->fetchColumn();

$projectsByStatusStmt = $pdo->query("
    SELECT status, COUNT(*) AS cnt FROM projects GROUP BY status
");
$projectsByStatusRaw = $projectsByStatusStmt->fetchAll();
$projectsByStatus = ['devis' => 0, 'devis_envoye' => 0, 'valide' => 0, 'en_cours' => 0, 'recette' => 0, 'livre' => 0];
foreach ($projectsByStatusRaw as $row) {
    if (isset($projectsByStatus[$row['status']])) {
        $projectsByStatus[$row['status']] = (int)$row['cnt'];
    }
}

$projectsThisMonthStmt = $pdo->query("
    SELECT COUNT(*) FROM projects
    WHERE MONTH(created_at) = MONTH(NOW())
      AND YEAR(created_at)  = YEAR(NOW())
");
$projectsThisMonth = (int)$projectsThisMonthStmt->fetchColumn();

// ── Messages non lus (par les admins) ─────────────────────────────────────────
$unreadStmt = $pdo->query("
    SELECT COUNT(DISTINCT m.id)
    FROM messages m
    INNER JOIN conversations c ON m.conversation_id = c.id
    WHERE m.sender_id NOT IN (SELECT id FROM users WHERE role IN ('developer', 'marketing'))
      AND m.id NOT IN (
          SELECT mr.message_id FROM message_reads mr
          INNER JOIN users u ON mr.user_id = u.id
          WHERE u.role IN ('developer', 'marketing')
      )
");
$unreadMessages = (int)$unreadStmt->fetchColumn();

$totalConvStmt    = $pdo->query("SELECT COUNT(*) FROM conversations");
$totalConversations = (int)$totalConvStmt->fetchColumn();

// ── Revenus ────────────────────────────────────────────────────────────────────
$revStmt = $pdo->query("
    SELECT
        SUM(CASE WHEN status = 'paye' THEN montant ELSE 0 END)       AS total,
        SUM(CASE WHEN status = 'en_attente' THEN montant ELSE 0 END) AS pending,
        SUM(CASE WHEN status = 'paye'
                  AND MONTH(date_paiement) = MONTH(NOW())
                  AND YEAR(date_paiement)  = YEAR(NOW())
             THEN montant ELSE 0 END) AS month
    FROM finances
");
$rev = $revStmt->fetch();
$revenueTotal   = round((float)($rev['total']   ?? 0), 2);
$revenuePending = round((float)($rev['pending'] ?? 0), 2);
$revenueMonth   = round((float)($rev['month']   ?? 0), 2);

// ── Revenus 6 derniers mois ───────────────────────────────────────────────────
$rev6Stmt = $pdo->query("
    SELECT
        DATE_FORMAT(date_paiement, '%Y-%m') AS month_key,
        DATE_FORMAT(date_paiement, '%b %Y') AS month_label,
        SUM(montant) AS total
    FROM finances
    WHERE status = 'paye'
      AND date_paiement >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
    GROUP BY month_key, month_label
    ORDER BY month_key ASC
");
$revenueByMonth = $rev6Stmt->fetchAll();

// ── Taux de conversion contact → client ──────────────────────────────────────
$csStmt = $pdo->query("SELECT COUNT(*) FROM contact_submissions");
$csTotal = (int)$csStmt->fetchColumn();

$csConvStmt = $pdo->query("SELECT COUNT(*) FROM contact_submissions WHERE user_id IS NOT NULL");
$csConverted = (int)$csConvStmt->fetchColumn();

$conversionRate = $csTotal > 0 ? round($csConverted / $csTotal * 100, 1) : 0;

// ── Activité récente (10 dernières actions) ───────────────────────────────────
$activityStmt = $pdo->query("
    (SELECT 'new_client' AS type, CONCAT(prenom, ' ', nom) AS label, created_at, id AS ref_id FROM users WHERE role = 'client' ORDER BY created_at DESC LIMIT 5)
    UNION ALL
    (SELECT 'new_project', CONCAT(nom, ' (', type, ')'), created_at, id FROM projects ORDER BY created_at DESC LIMIT 5)
    UNION ALL
    (SELECT 'new_message', CONCAT('Message #', m.id, ' — conv. ', m.conversation_id), m.created_at, m.id
     FROM messages m ORDER BY m.created_at DESC LIMIT 5)
    ORDER BY created_at DESC
    LIMIT 10
");
$recentActivity = $activityStmt->fetchAll();

// ── Réponse finale ─────────────────────────────────────────────────────────────
jsonResponse([
    'success'             => true,
    'total_clients'       => $totalClients,
    'new_clients_month'   => $newClientsMonth,
    'total_projects'      => $totalProjects,
    'projects_by_status'  => $projectsByStatus,
    'projects_this_month' => $projectsThisMonth,
    'unread_messages'     => $unreadMessages,
    'total_conversations' => $totalConversations,
    'revenue_total'       => $revenueTotal,
    'revenue_month'       => $revenueMonth,
    'revenue_pending'     => $revenuePending,
    'revenue_by_month'    => $revenueByMonth,
    'conversion_rate'     => $conversionRate,
    'recent_activity'     => $recentActivity,
]);
