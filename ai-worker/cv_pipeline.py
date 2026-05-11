import os
import json
import cv2
import numpy as np
import mysql.connector
from ultralytics import YOLO

# Two models — detection for ball tracking, pose for skeletal analysis
model_detect = YOLO('yolov8n.pt')
model_pose   = YOLO('yolov8n-pose.pt')

BALL_CLASSES = {32}  # COCO: sports ball

# COCO 17-keypoint skeleton connections
SKELETON_PAIRS = [
    (5, 6), (5, 7), (7, 9), (6, 8), (8, 10),
    (5, 11), (6, 12), (11, 12),
    (11, 13), (13, 15), (12, 14), (14, 16),
    (0, 5), (0, 6),
]

def get_db_connection():
    return mysql.connector.connect(
        host=os.getenv('DB_HOST', 'db'),
        user=os.getenv('DB_USER', 'hawkvision'),
        password=os.getenv('DB_PASSWORD', 'hawkpass'),
        database=os.getenv('DB_NAME', 'hawkvision')
    )

def angle_between(a, b, c):
    a, b, c = np.array(a, dtype=float), np.array(b, dtype=float), np.array(c, dtype=float)
    ba, bc = a - b, c - b
    cos_val = np.dot(ba, bc) / (np.linalg.norm(ba) * np.linalg.norm(bc) + 1e-9)
    return float(np.degrees(np.arccos(np.clip(cos_val, -1.0, 1.0))))

def detect_stumps_color(frame, frame_w, frame_h):
    """Color-based stump detection — yellow/orange or white stumps."""
    hsv = cv2.cvtColor(frame, cv2.COLOR_BGR2HSV)
    yellow = cv2.inRange(hsv, np.array([12, 80, 100]), np.array([38, 255, 255]))
    white  = cv2.inRange(hsv, np.array([0, 0, 180]),   np.array([180, 40, 255]))
    mask   = cv2.bitwise_or(yellow, white)
    k      = np.ones((3, 3), np.uint8)
    mask   = cv2.morphologyEx(cv2.morphologyEx(mask, cv2.MORPH_CLOSE, k), cv2.MORPH_OPEN, k)

    contours, _ = cv2.findContours(mask, cv2.RETR_EXTERNAL, cv2.CHAIN_APPROX_SIMPLE)
    candidates = []
    for cnt in contours:
        x, y, w, h = cv2.boundingRect(cnt)
        if h > w * 1.5 and frame_h * 0.03 < h < frame_h * 0.6:
            candidates.append({'cx': x + w // 2, 'top': y, 'bottom': y + h})
    return candidates

def project_trajectory(frames_data, fps, frame_w, frame_h):
    """Fit a degree-2 polynomial to detected ball positions and project forward."""
    detected = [(f['f'], f['x'], f['y']) for f in frames_data if f['x'] is not None]
    if len(detected) < 5:
        return []
    fa = np.array([d[0] for d in detected], dtype=float)
    xa = np.array([d[1] for d in detected], dtype=float)
    ya = np.array([d[2] for d in detected], dtype=float)
    try:
        px = np.polyfit(fa, xa, 2)
        py = np.polyfit(fa, ya, 2)
    except Exception:
        return []
    extend = int(fps * 0.5)
    result = []
    for f in range(int(fa[0]), int(fa[-1]) + extend + 1):
        proj_x = float(np.polyval(px, f))
        proj_y = float(np.polyval(py, f))
        if -frame_w * 0.2 <= proj_x <= frame_w * 1.2 and -frame_h * 0.2 <= proj_y <= frame_h * 1.2:
            result.append({'f': f, 'x': round(proj_x, 1), 'y': round(proj_y, 1)})
    return result

def analyze_bowling(pose_frames, frame_w, frame_h):
    """Rule-based bowling technique analysis from pose keypoints."""
    valid = [pf for pf in pose_frames if pf.get('kp')]
    if not valid:
        return []
    valid.sort(key=lambda pf: sum(k['v'] for k in pf['kp']), reverse=True)
    lm = {
        k['id']: (k['x'] * frame_w, k['y'] * frame_h)
        for k in valid[0]['kp'] if k['v'] > 0.25
    }

    def pt(kid): return lm.get(kid)

    findings = []

    # Action type: shoulder tilt
    ls, rs = pt(5), pt(6)
    if ls and rs:
        dx, dy = abs(ls[0] - rs[0]), abs(ls[1] - rs[1])
        tilt = dy / (dx + 1e-6)
        if tilt < 0.2:
            findings.append({'label': 'Action Type', 'value': 'Side-on', 'status': 'good',
                             'detail': 'Shoulders rotate efficiently — optimal for swing and seam'})
        elif tilt < 0.5:
            findings.append({'label': 'Action Type', 'value': 'Chest-on', 'status': 'warn',
                             'detail': 'Mixed action — can place stress on lower back over time'})
        else:
            findings.append({'label': 'Action Type', 'value': 'Front-on', 'status': 'warn',
                             'detail': 'Front-on action — higher injury risk for pace bowlers'})

    # Bowling arm straightness (right-handed: shoulder=6, elbow=8, wrist=10)
    r_sh, r_el, r_wr = pt(6), pt(8), pt(10)
    if r_sh and r_el and r_wr:
        ang = angle_between(r_sh, r_el, r_wr)
        if ang >= 165:
            findings.append({'label': 'Bowling Arm', 'value': f'{ang:.0f}° — Straight', 'status': 'good',
                             'detail': 'Arm fully extended at release — legal delivery'})
        elif ang >= 145:
            findings.append({'label': 'Bowling Arm', 'value': f'{ang:.0f}° — Borderline', 'status': 'warn',
                             'detail': 'Slight elbow flex — monitor for chucking call'})
        else:
            findings.append({'label': 'Bowling Arm', 'value': f'{ang:.0f}° — Bent arm', 'status': 'bad',
                             'detail': 'Significant elbow bend — likely to be called a throw'})

    # Front knee brace (left leg: hip=11, knee=13, ankle=15)
    l_hi, l_kn, l_an = pt(11), pt(13), pt(15)
    if l_hi and l_kn and l_an:
        ang = angle_between(l_hi, l_kn, l_an)
        if ang >= 160:
            findings.append({'label': 'Front Knee', 'value': f'{ang:.0f}° — Braced', 'status': 'good',
                             'detail': 'Stiff front knee — maximises pace and accuracy'})
        elif ang >= 125:
            findings.append({'label': 'Front Knee', 'value': f'{ang:.0f}° — Bent', 'status': 'warn',
                             'detail': 'Bent front knee — energy leaks through the crease'})
        else:
            findings.append({'label': 'Front Knee', 'value': f'{ang:.0f}° — Collapsed', 'status': 'bad',
                             'detail': 'Front knee collapsed — significant pace and control loss'})

    # Head stability
    nose = pt(0)
    if nose and ls and rs:
        sh_mid_x = (ls[0] + rs[0]) / 2
        offset = (nose[0] - sh_mid_x) / (frame_w + 1e-6)
        if abs(offset) < 0.04:
            findings.append({'label': 'Head Stability', 'value': 'Upright & centred', 'status': 'good',
                             'detail': 'Head level over body — consistent release point'})
        else:
            side = 'left' if offset < 0 else 'right'
            findings.append({'label': 'Head Stability', 'value': f'Tilting {side}', 'status': 'warn',
                             'detail': f'Head tilting {side} — affects release point consistency'})

    # Guide (non-bowling) arm: shoulder=5, elbow=7
    l_sh, l_el = pt(5), pt(7)
    if l_sh and l_el:
        if l_el[1] < l_sh[1]:
            findings.append({'label': 'Guide Arm', 'value': 'Raised — balanced', 'status': 'good',
                             'detail': 'Non-bowling arm elevated — drives hip-shoulder rotation'})
        else:
            findings.append({'label': 'Guide Arm', 'value': 'Low — check balance', 'status': 'warn',
                             'detail': 'Guide arm too low — reduces shoulder rotation and pace'})

    # Delivery stride (ankle to ankle distance as % of body height)
    l_ankle, r_ankle = pt(15), pt(16)
    l_shoulder = pt(5)
    if l_ankle and r_ankle and l_shoulder:
        stride_px = abs(l_ankle[0] - r_ankle[0])
        # Rough body height from shoulder to ankle
        body_h_px = abs(l_shoulder[1] - l_ankle[1]) + 1e-6
        stride_ratio = stride_px / body_h_px
        if stride_ratio > 1.0:
            findings.append({'label': 'Delivery Stride', 'value': 'Long stride', 'status': 'good',
                             'detail': 'Wide delivery stride — good leverage for pace'})
        elif stride_ratio > 0.5:
            findings.append({'label': 'Delivery Stride', 'value': 'Medium stride', 'status': 'warn',
                             'detail': 'Moderate stride — some extra pace available'})
        else:
            findings.append({'label': 'Delivery Stride', 'value': 'Short stride', 'status': 'bad',
                             'detail': 'Short delivery stride — limits pace generation'})

    return findings

def process_video(session_id, video_path):
    print(f"[{session_id}] Starting pipeline on {video_path}")
    db = get_db_connection()
    cursor = db.cursor()

    try:
        cursor.execute("UPDATE sessions SET status = 'processing' WHERE id = %s", (session_id,))
        db.commit()

        cap = cv2.VideoCapture(video_path)
        if not cap.isOpened():
            raise Exception("Cannot open video file")

        fps      = cap.get(cv2.CAP_PROP_FPS) or 30.0
        frame_w  = int(cap.get(cv2.CAP_PROP_FRAME_WIDTH))
        frame_h  = int(cap.get(cv2.CAP_PROP_FRAME_HEIGHT))

        cursor.execute("UPDATE sessions SET fps = %s WHERE id = %s", (fps, session_id))
        db.commit()

        frames_data      = []
        pose_frames      = []
        stump_candidates = []
        frame_idx        = 0

        while True:
            ret, frame = cap.read()
            if not ret:
                break

            # ── Ball detection ──────────────────────────────────────────────
            det = model_detect(frame, verbose=False)[0]
            best_ball, best_conf = None, 0.15

            for box in det.boxes:
                cls_id = int(box.cls[0].item())
                conf   = float(box.conf[0].item())
                if cls_id in BALL_CLASSES and conf > best_conf:
                    best_ball, best_conf = box, conf

            # Fallback: smallest high-confidence non-person object
            if best_ball is None:
                max_area = frame_w * frame_h * 0.015
                min_area = float('inf')
                for box in det.boxes:
                    cls_id = int(box.cls[0].item())
                    conf   = float(box.conf[0].item())
                    if cls_id == 0 or conf < 0.3:
                        continue
                    x1, y1, x2, y2 = box.xyxy[0].tolist()
                    area = (x2 - x1) * (y2 - y1)
                    if area < min_area and area < max_area:
                        min_area, best_ball, best_conf = area, box, conf

            if best_ball is not None:
                x1, y1, x2, y2 = best_ball.xyxy[0].tolist()
                cx, cy = (x1 + x2) / 2, (y1 + y2) / 2
                frames_data.append({'f': frame_idx, 'x': round(cx, 1), 'y': round(cy, 1), 'conf': round(best_conf, 3)})
            else:
                frames_data.append({'f': frame_idx, 'x': None, 'y': None, 'conf': 0.0})

            # ── Pose detection (every 2nd frame) ────────────────────────────
            if frame_idx % 2 == 0:
                pose_res = model_pose(frame, verbose=False)[0]
                if pose_res.keypoints is not None and len(pose_res.boxes) > 0:
                    best_p = max(range(len(pose_res.boxes)),
                                 key=lambda i: float(pose_res.boxes[i].conf[0]))
                    kp_data = pose_res.keypoints.data[best_p]
                    kps = []
                    for kid, row in enumerate(kp_data.tolist()):
                        x, y, v = row
                        if v > 0.1:
                            kps.append({'id': kid,
                                        'x': round(x / frame_w, 4),
                                        'y': round(y / frame_h, 4),
                                        'v': round(float(v), 3)})
                    if kps:
                        pose_frames.append({'f': frame_idx, 'kp': kps})

            # ── Stump detection (first 15 frames only) ───────────────────────
            if frame_idx < 15:
                stump_candidates.extend(detect_stumps_color(frame, frame_w, frame_h))

            frame_idx += 1

        cap.release()

        # ── Bounce detection ────────────────────────────────────────────────
        bounces = []
        seq = [(f['f'], f['x'], f['y']) for f in frames_data if f['x'] is not None]
        for i in range(2, len(seq) - 1):
            f0, x0, y0 = seq[i - 2]
            f1, x1, y1 = seq[i - 1]
            f2, x2, y2 = seq[i]
            if f2 - f1 > 5 or f1 - f0 > 5:
                continue
            if (y1 - y0) > 2 and (y2 - y1) < -2:
                bounces.append({'f': f1, 'x': x1, 'y': y1})

        # ── Stump aggregation ────────────────────────────────────────────────
        stumps_info = None
        if stump_candidates:
            # Deduplicate nearby candidates
            unique = []
            for s in stump_candidates:
                if not any(abs(s['cx'] - u['cx']) < 25 for u in unique):
                    unique.append(s)
            unique.sort(key=lambda s: s['cx'])
            left_s  = [s for s in unique if s['cx'] < frame_w * 0.5]
            right_s = [s for s in unique if s['cx'] >= frame_w * 0.5]
            def avg_group(grp):
                if not grp:
                    return None
                return {'x': int(sum(s['cx'] for s in grp) / len(grp)),
                        'top': int(min(s['top'] for s in grp)),
                        'bottom': int(max(s['bottom'] for s in grp))}
            stumps_info = {'left': avg_group(left_s), 'right': avg_group(right_s)}

        # ── Speed calculation ─────────────────────────────────────────────────
        # Wicket-to-wicket = 20.12 m (standard cricket pitch).
        # If both stump ends detected we refine with pixel calibration,
        # otherwise we fall back to the standard assumption.
        speed_kmh = 0.0
        first_f = next((f['f'] for f in frames_data if f['x'] is not None), -1)
        last_f  = next((f['f'] for f in reversed(frames_data) if f['x'] is not None), -1)
        if fps > 0 and last_f > first_f:
            time_elapsed = (last_f - first_f) / fps
            distance_m   = 20.12  # wicket-to-wicket default

            if stumps_info and stumps_info.get('left') and stumps_info.get('right'):
                pixel_pitch = abs(stumps_info['right']['x'] - stumps_info['left']['x'])
                if pixel_pitch > 10:
                    px_per_m = pixel_pitch / 20.12
                    ball_pts = [(f['x'], f['y']) for f in frames_data if f['x'] is not None]
                    if len(ball_pts) >= 2:
                        total_px = sum(
                            np.hypot(ball_pts[i][0] - ball_pts[i-1][0],
                                     ball_pts[i][1] - ball_pts[i-1][1])
                            for i in range(1, len(ball_pts))
                        )
                        distance_m = total_px / px_per_m

            speed_kmh = round((distance_m / time_elapsed) * 3.6, 1) if time_elapsed > 0 else 0.0

        # ── Trajectory projection ─────────────────────────────────────────────
        projection = project_trajectory(frames_data, fps, frame_w, frame_h)

        # ── Bowling analysis ──────────────────────────────────────────────────
        analysis = analyze_bowling(pose_frames, frame_w, frame_h)

        track_data = {
            'frames':       frames_data,
            'bounces':      bounces,
            'speed_kmh':    speed_kmh,
            'video_width':  frame_w,
            'video_height': frame_h,
            'pose_frames':  pose_frames,
            'projection':   projection,
            'stumps':       stumps_info,
            'analysis':     analysis,
        }

        cursor.execute(
            "INSERT INTO session_tracks (session_id, track_data) VALUES (%s, %s)",
            (session_id, json.dumps(track_data))
        )
        cursor.execute("UPDATE sessions SET status = 'done' WHERE id = %s", (session_id,))
        db.commit()
        print(f"[{session_id}] Done. Speed={speed_kmh} km/h, Bounces={len(bounces)}, "
              f"PoseFrames={len(pose_frames)}, Analysis={len(analysis)} findings")

    except Exception as e:
        import traceback
        print(f"[{session_id}] Error: {e}")
        traceback.print_exc()
        cursor.execute("UPDATE sessions SET status = 'failed' WHERE id = %s", (session_id,))
        db.commit()
    finally:
        cursor.close()
        db.close()

if __name__ == "__main__":
    print("CV pipeline loaded.")
