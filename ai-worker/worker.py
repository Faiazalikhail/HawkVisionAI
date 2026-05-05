import os
import json
import time
from redis import Redis
from cv_pipeline import process_video

redis_url = os.getenv('REDIS_HOST', 'redis')
redis_conn = Redis(host=redis_url, port=6379, decode_responses=True)

if __name__ == '__main__':
    print("Starting custom Redis worker...")
    while True:
        try:
            # BRPOP blocks until an item is available in the list
            queue_name, payload = redis_conn.brpop('raw_video_jobs', timeout=0)
            data = json.loads(payload)
            session_id = data.get('session_id')
            video_path = data.get('video_path')

            if session_id and video_path:
                print(f"Received job for session {session_id}")
                process_video(session_id, video_path)

        except Exception as e:
            print(f"Worker error: {e}")
            time.sleep(2)
