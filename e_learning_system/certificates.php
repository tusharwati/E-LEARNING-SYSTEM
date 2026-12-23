<?php

function get_course_completion($conn, $user_id, $course_id)
{
    $stmt = $conn->prepare(
        "SELECT COUNT(l.id) AS total_lessons,
                COUNT(lp.lesson_id) AS completed_lessons
         FROM lessons l
         LEFT JOIN lesson_progress lp
           ON lp.lesson_id = l.id AND lp.user_id = ?
         WHERE l.course_id = ?"
    );
    $stmt->bind_param("ii", $user_id, $course_id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();

    $total = (int) ($row['total_lessons'] ?? 0);
    $completed = (int) ($row['completed_lessons'] ?? 0);
    $percent = $total > 0 ? (int) round(($completed / $total) * 100) : 0;

    return [
        'total_lessons' => $total,
        'completed_lessons' => $completed,
        'percent' => min(100, $percent),
        'is_complete' => $total > 0 && $completed >= $total,
    ];
}

function generate_certificate_code()
{
    return 'LS-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(4)));
}

function get_certificate_for_user_course($conn, $user_id, $course_id)
{
    $stmt = $conn->prepare(
        "SELECT cert.id, cert.user_id, cert.course_id, cert.certificate_code, cert.issued_at,
                u.name AS learner_name, u.email AS learner_email,
                c.title AS course_title, c.description AS course_description
         FROM certificates cert
         JOIN users u ON u.id = cert.user_id
         JOIN courses c ON c.id = cert.course_id
         WHERE cert.user_id = ? AND cert.course_id = ?
         LIMIT 1"
    );
    $stmt->bind_param("ii", $user_id, $course_id);
    $stmt->execute();
    return $stmt->get_result()->fetch_assoc() ?: null;
}

function issue_certificate_if_eligible($conn, $user_id, $course_id)
{
    $enrollment_stmt = $conn->prepare(
        "SELECT id FROM course_enrollments WHERE user_id = ? AND course_id = ? LIMIT 1"
    );
    $enrollment_stmt->bind_param("ii", $user_id, $course_id);
    $enrollment_stmt->execute();
    if (!$enrollment_stmt->get_result()->fetch_assoc()) {
        return null;
    }

    $existing = get_certificate_for_user_course($conn, $user_id, $course_id);
    if ($existing) {
        return $existing;
    }

    $completion = get_course_completion($conn, $user_id, $course_id);
    if (!$completion['is_complete']) {
        return null;
    }

    for ($attempt = 0; $attempt < 5; $attempt++) {
        $code = generate_certificate_code();
        $stmt = $conn->prepare(
            "INSERT IGNORE INTO certificates (user_id, course_id, certificate_code)
             VALUES (?, ?, ?)"
        );
        $stmt->bind_param("iis", $user_id, $course_id, $code);
        $stmt->execute();

        $created = get_certificate_for_user_course($conn, $user_id, $course_id);
        if ($created) {
            return $created;
        }
    }

    return null;
}

function get_user_certificates($conn, $user_id)
{
    $stmt = $conn->prepare(
        "SELECT cert.id, cert.course_id, cert.certificate_code, cert.issued_at,
                c.title AS course_title, c.description AS course_description
         FROM certificates cert
         JOIN courses c ON c.id = cert.course_id
         WHERE cert.user_id = ?
         ORDER BY cert.issued_at DESC"
    );
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

function get_certificate_by_id($conn, $cert_id)
{
    $stmt = $conn->prepare(
        "SELECT cert.id, cert.user_id, cert.course_id, cert.certificate_code, cert.issued_at,
                u.name AS learner_name, u.email AS learner_email,
                c.title AS course_title, c.description AS course_description
         FROM certificates cert
         JOIN users u ON u.id = cert.user_id
         JOIN courses c ON c.id = cert.course_id
         WHERE cert.id = ?
         LIMIT 1"
    );
    $stmt->bind_param("i", $cert_id);
    $stmt->execute();
    return $stmt->get_result()->fetch_assoc() ?: null;
}

function get_certificate_by_code($conn, $code)
{
    $stmt = $conn->prepare(
        "SELECT cert.id, cert.user_id, cert.course_id, cert.certificate_code, cert.issued_at,
                u.name AS learner_name,
                c.title AS course_title, c.description AS course_description
         FROM certificates cert
         JOIN users u ON u.id = cert.user_id
         JOIN courses c ON c.id = cert.course_id
         WHERE cert.certificate_code = ?
         LIMIT 1"
    );
    $stmt->bind_param("s", $code);
    $stmt->execute();
    return $stmt->get_result()->fetch_assoc() ?: null;
}

function sync_user_certificates($conn, $user_id)
{
    $stmt = $conn->prepare(
        "SELECT DISTINCT c.id
         FROM courses c
         LEFT JOIN course_enrollments e ON e.course_id = c.id AND e.user_id = ?
         LEFT JOIN lessons l ON l.course_id = c.id
         LEFT JOIN lesson_progress lp ON lp.lesson_id = l.id AND lp.user_id = ?
         WHERE e.user_id IS NOT NULL OR lp.user_id IS NOT NULL"
    );
    $stmt->bind_param("ii", $user_id, $user_id);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

    foreach ($rows as $row) {
        issue_certificate_if_eligible($conn, $user_id, (int) $row['id']);
    }
}
