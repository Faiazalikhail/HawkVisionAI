import os
import json
import uuid
import cv2
import mysql.connector
from datetime import datetime
from ultralytics import YOLO

# Initialize model once when script loads
model = YOLO('yolov8n.pt')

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
        # Update status to processing
        cursor.execute("UPDATE sessions SET status = 'processing' WHERE id = %s", (session_id,))
        db.commit()

        # Open video
        cap = cv2.VideoCapture(video_path)
        if not cap.isOpened():
            raise Exception("Could not open video file")

        fps = cap.get(cv2.CAP_PROP_FPS)
        # Update fps in sessions table
        cursor.execute("UPDATE sessions SET fps = %s WHERE id = %s", (fps, session_id))
        db.commit()

        frames_data = []
        bounces = []
        frame_idx = 0

        # Keep track of previous positions for basic bounce detection (change in y direction)
        prev_y = None
        prev_dy = None

        while True:
            ret, frame = cap.read()
            if not ret:
                break

            # Run YOLO inference
            results = model(frame, verbose=False)[0]

            # Find the "sports ball" (class id 32 in COCO, or we just find the most likely ball-like object)
            # YOLOv8 coco classes: 0: person, 32: sports ball, 34: baseball bat
            best_ball = None
            best_conf = 0.0

            for box in results.boxes:
                cls_id = int(box.cls[0].item())
                conf = box.conf[0].item()
                if cls_id == 32 and conf > best_conf: # sports ball
                    best_ball = box
                    best_conf = conf

            if best_ball:
                x1, y1, x2, y2 = best_ball.xyxy[0].tolist()
                cx = (x1 + x2) / 2
                cy = (y1 + y2) / 2

                frames_data.append({
                    "f": frame_idx,
                    "x": cx,
                    "y": cy,
                    "conf": best_conf
                })

                # Simple bounce detection heuristic: ball is moving down, then moves up
                if prev_y is not None:
                    dy = cy - prev_y
                    if prev_dy is not None and prev_dy > 0 and dy < 0:
                        # Ball bounced!
                        bounces.append({
                            "f": frame_idx,
                            "x": cx,
                            "y": cy
                        })
                    prev_dy = dy
                prev_y = cy
            else:
                frames_data.append({
                    "f": frame_idx,
                    "x": None,
                    "y": None,
                    "conf": 0.0
                })
                prev_y = None
                prev_dy = None

            frame_idx += 1

        cap.release()

        # Improve Speed calculation logic based on physical properties
        speed_kmh = 0.0
        if fps and fps > 0 and len(bounces) > 0:
            # Assume pitch length is ~20.12 meters (cricket pitch length).
            # The ball travels from the start of track to the bounce, or end of track.
            # Estimate: Ball travels roughly 20 meters over the tracked frames.
            # Real world speed estimation is more complex, requiring homography.
            # Here we provide a more reasonable estimation based on frames elapsed.
            first_frame_tracked = -1
            last_frame_tracked = -1
            for f in frames_data:
                if f['x'] is not None:
                    if first_frame_tracked == -1:
                        first_frame_tracked = f['f']
                    last_frame_tracked = f['f']

            if last_frame_tracked > first_frame_tracked:
                frames_elapsed = last_frame_tracked - first_frame_tracked
                time_elapsed = frames_elapsed / fps
                # Assume 20.12m distance. Speed = distance / time
                speed_mps = 20.12 / time_elapsed if time_elapsed > 0 else 0
                speed_kmh = speed_mps * 3.6

        track_data = {
            "frames": frames_data,
            "bounces": bounces,
            "speed_kmh": speed_kmh
        }

        # Save results to DB
        cursor.execute(
            "INSERT INTO session_tracks (session_id, track_data) VALUES (%s, %s)",
            (session_id, json.dumps(track_data))
        )

        cursor.execute("UPDATE sessions SET status = 'done' WHERE id = %s", (session_id,))
        db.commit()
        print(f"Finished processing session {session_id}")

    except Exception as e:
        print(f"Error processing session {session_id}: {e}")
        cursor.execute("UPDATE sessions SET status = 'failed' WHERE id = %s", (session_id,))
        db.commit()
    finally:
        cursor.close()
        db.close()

if __name__ == "__main__":
    # Test block
    print("CV pipeline loaded.")
