import os
import json
import cv2
import mysql.connector
from ultralytics import YOLO

model = YOLO('yolov8n.pt')

# COCO class IDs that could represent a ball
BALL_CLASSES = {32}  # sports ball

def get_db_connection():
    return mysql.connector.connect(
        host=os.getenv('DB_HOST', 'db'),
        user=os.getenv('DB_USER', 'hawkvision'),
        password=os.getenv('DB_PASSWORD', 'hawkpass'),
        database=os.getenv('DB_NAME', 'hawkvision')
    )

def process_video(session_id, video_path):
    print(f"Starting processing for session {session_id} on video {video_path}")
    db = get_db_connection()
    cursor = db.cursor()

    try:
        cursor.execute("UPDATE sessions SET status = 'processing' WHERE id = %s", (session_id,))
        db.commit()

        cap = cv2.VideoCapture(video_path)
        if not cap.isOpened():
            raise Exception("Could not open video file")

        fps = cap.get(cv2.CAP_PROP_FPS)
        frame_width = int(cap.get(cv2.CAP_PROP_FRAME_WIDTH))
        frame_height = int(cap.get(cv2.CAP_PROP_FRAME_HEIGHT))

        cursor.execute("UPDATE sessions SET fps = %s WHERE id = %s", (fps, session_id))
        db.commit()

        frames_data = []
        frame_idx = 0

        while True:
            ret, frame = cap.read()
            if not ret:
                break

            results = model(frame, verbose=False)[0]

            best_ball = None
            best_conf = 0.15  # minimum confidence threshold

            # Primary: look for class 32 (sports ball)
            for box in results.boxes:
                cls_id = int(box.cls[0].item())
                conf = box.conf[0].item()
                if cls_id in BALL_CLASSES and conf > best_conf:
                    best_ball = box
                    best_conf = conf

            # Fallback: pick the smallest non-person bounding box with reasonable confidence.
            # Cricket balls are small relative to the frame, so max 2% of total frame area.
            if best_ball is None:
                max_ball_area = frame_width * frame_height * 0.02
                min_area = float('inf')
                for box in results.boxes:
                    cls_id = int(box.cls[0].item())
                    conf = box.conf[0].item()
                    if cls_id == 0 or conf < 0.3:  # skip persons and low-confidence
                        continue
                    x1, y1, x2, y2 = box.xyxy[0].tolist()
                    area = (x2 - x1) * (y2 - y1)
                    if area < min_area and area < max_ball_area:
                        min_area = area
                        best_ball = box
                        best_conf = conf

            if best_ball is not None:
                x1, y1, x2, y2 = best_ball.xyxy[0].tolist()
                cx = (x1 + x2) / 2
                cy = (y1 + y2) / 2
                frames_data.append({"f": frame_idx, "x": cx, "y": cy, "conf": round(best_conf, 3)})
            else:
                frames_data.append({"f": frame_idx, "x": None, "y": None, "conf": 0.0})

            frame_idx += 1

        cap.release()

        # Bounce detection using a sliding window to reduce noise.
        # A bounce = ball moving downward for multiple frames then moving upward.
        bounces = []
        detected = [(f['f'], f['x'], f['y']) for f in frames_data if f['x'] is not None]

        for i in range(2, len(detected) - 1):
            fi_2, xi_2, yi_2 = detected[i - 2]
            fi_1, xi_1, yi_1 = detected[i - 1]
            fi,   xi,   yi   = detected[i]

            # Only consider frames that are close together (no large gaps)
            if fi - fi_1 > 5 or fi_1 - fi_2 > 5:
                continue

            dy_prev = yi_1 - yi_2
            dy_curr = yi   - yi_1

            # y increases downward in image space; bounce = was going down, now going up
            if dy_prev > 2 and dy_curr < -2:
                bounces.append({"f": fi_1, "x": xi_1, "y": yi_1})

        # Speed estimation: no longer gated on bounce detection.
        # Assumes the ball travels ~20.12 m (cricket pitch length) across all detected frames.
        speed_kmh = 0.0
        if fps and fps > 0:
            first_tracked = next((f['f'] for f in frames_data if f['x'] is not None), -1)
            last_tracked  = next((f['f'] for f in reversed(frames_data) if f['x'] is not None), -1)

            if last_tracked > first_tracked:
                time_elapsed = (last_tracked - first_tracked) / fps
                speed_kmh = round((20.12 / time_elapsed) * 3.6, 1) if time_elapsed > 0 else 0.0

        track_data = {
            "frames": frames_data,
            "bounces": bounces,
            "speed_kmh": speed_kmh,
            "video_width": frame_width,
            "video_height": frame_height,
        }

        cursor.execute(
            "INSERT INTO session_tracks (session_id, track_data) VALUES (%s, %s)",
            (session_id, json.dumps(track_data))
        )
        cursor.execute("UPDATE sessions SET status = 'done' WHERE id = %s", (session_id,))
        db.commit()
        print(f"Finished processing session {session_id}. Speed: {speed_kmh} km/h, Bounces: {len(bounces)}")

    except Exception as e:
        print(f"Error processing session {session_id}: {e}")
        cursor.execute("UPDATE sessions SET status = 'failed' WHERE id = %s", (session_id,))
        db.commit()
    finally:
        cursor.close()
        db.close()

if __name__ == "__main__":
    print("CV pipeline loaded.")
