#!/usr/bin/env python3
"""Show number of days of recording available for every camera on a Dahua NVR."""
import os
import re
from datetime import date, datetime
from getpass import getpass

import requests
from requests.auth import HTTPDigestAuth

BASE = os.getenv("NVR_URL", "http://117.247.97.42:8080").rstrip("/")
USER = os.getenv("NVR_USER", "admin")

session = requests.Session()


def cgi(path):
    r = session.get(f"{BASE}/cgi-bin/{path}", timeout=30)
    r.raise_for_status()
    return r.text


def oldest_record(channel):
    """Return start time of oldest recording (channel is 1-based), or None."""
    obj = re.search(r"result=(\d+)", cgi("mediaFileFind.cgi?action=factory.create")).group(1)
    try:
        now = datetime.now().strftime("%Y-%m-%d%%20%H:%M:%S")
        try:
            cgi(f"mediaFileFind.cgi?action=findFile&object={obj}"
                f"&condition.Channel={channel}"
                f"&condition.StartTime=2000-01-01%2000:00:00"
                f"&condition.EndTime={now}")
        except requests.HTTPError as e:
            if e.response.status_code == 400:  # some firmware: no files found
                return None
            raise
        text = cgi(f"mediaFileFind.cgi?action=findNextFile&object={obj}&count=1")
        m = re.search(r"items\[0\]\.StartTime=([\d-]+ [\d:]+)", text)
        return m.group(1) if m else None
    finally:
        for action in ("close", "destroy"):
            try:
                cgi(f"mediaFileFind.cgi?action={action}&object={obj}")
            except requests.RequestException:
                pass


def camera_ips():
    """Map channel index (0-based) to camera IP from RemoteDevice config."""
    try:
        text = cgi("configManager.cgi?action=getConfig&name=RemoteDevice")
    except requests.RequestException:
        return {}
    return {int(i): ip for i, ip in
            re.findall(r"NETCAMERA_INFO_(\d+)\.Address=([^\r\n]*)", text)}


def main():
    session.auth = HTTPDigestAuth(USER, os.getenv("NVR_PASS") or getpass("NVR password: "))
    titles = cgi("configManager.cgi?action=getConfig&name=ChannelTitle")
    cameras = re.findall(r"ChannelTitle\[(\d+)\]\.Name=([^\r\n]*)", titles)

    ips = camera_ips()
    print(f"{'CH':<4}{'IP':<17}{'Camera':<32}{'Oldest recording':<22}Days")
    for index, name in cameras:
        channel = int(index) + 1
        ip = ips.get(int(index), "-")
        if ips and ip in ("-", "", "192.168.0.0"):  # no camera added
            continue
        try:
            start = oldest_record(channel)
        except (requests.RequestException, AttributeError):
            print(f"{channel:<4}{ip:<17}{name:<32}{'ERROR':<22}-")
            continue
        days = (date.today() - date.fromisoformat(start[:10])).days + 1 if start else 0
        print(f"{channel:<4}{ip:<17}{name:<32}{start or 'No recording':<22}{days}")


if __name__ == "__main__":
    main()