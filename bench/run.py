#!/usr/bin/env python3
"""One talk, three libraries, the same failures. See README.md.

    python3 bench/run.py [libraries, by a comma] [a part of the name of a case]

Needs Docker and Composer. Everything is done in /tmp/dialogs-bench; ports 8300 and 8400 must be free.
"""
import json
import os
import re
import shutil
import signal
import socket
import subprocess
import sys
import threading
import time
import urllib.error
import urllib.parse
import urllib.request
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer

HERE = os.path.dirname(os.path.abspath(__file__))
WORK = '/tmp/dialogs-bench'
RUN = WORK + '/run'
PERSON = {'id': 42, 'is_bot': False, 'first_name': 'P', 'language_code': 'en'}
CHAT = {'id': 42, 'type': 'private', 'first_name': 'P'}
BOT = {'id': 123456789, 'is_bot': True, 'first_name': 'B', 'username': 'bench_bot'}

said = []  # (who, text, message id, keyboard)
faults = []  # (a part of the text, '502' or 'kill'): each happens once
lock = threading.Lock()
ids = {'message': 100, 'update': 1000}


def body_of(headers, body):
    kind = headers.get('Content-Type', '')
    if 'json' in kind:
        return json.loads(body or b'{}')
    if 'multipart' in kind:
        boundary = re.search('boundary="?([^";]+)', kind).group(1).encode()
        fields = {}
        for part in body.split(b'--' + boundary):
            name = re.search(rb'name="([^"]+)"', part)
            if name:
                fields[name.group(1).decode()] = part.split(b'\r\n\r\n', 1)[1].rsplit(b'\r\n', 1)[0].decode()
        return fields
    return dict(urllib.parse.parse_qsl(body.decode()))


class Telegram(BaseHTTPRequestHandler):
    protocol_version = 'HTTP/1.1'

    def log_message(self, *arguments):
        pass

    def do_GET(self):
        self.do_POST()

    def do_POST(self):
        data = body_of(self.headers, self.rfile.read(int(self.headers.get('Content-Length', 0))))
        method = self.path.split('?')[0].rsplit('/', 1)[1].lower()
        time.sleep(0.05)
        result = True

        if method == 'sendmessage':
            with lock:
                fault = next((fault for fault in faults if fault[0] in data['text']), None)
                if fault:
                    faults.remove(fault)
            if fault:
                said.append(('-- ' + fault[1], data['text'], None, None))
                if fault[1] == 'kill':
                    with open(RUN + '/pid') as file:
                        os.kill(int(file.read()), signal.SIGKILL)
                # not a dropped connection: curl may repeat such a request by itself
                return self.answer(502, {'ok': False, 'error_code': 502, 'description': 'Bad Gateway'})
            keyboard = data.get('reply_markup')
            keyboard = json.loads(keyboard) if isinstance(keyboard, str) else keyboard
            with lock:
                ids['message'] += 1
                said.append(('bot', data['text'], ids['message'], keyboard))
                result = message(ids['message'], data['text'])
        elif method.startswith('edit'):
            result = message(int(data.get('message_id', 1)), 'x')

        self.answer(200, {'ok': True, 'result': result})

    def answer(self, status, content):
        content = json.dumps(content).encode()
        self.send_response(status)
        self.send_header('Content-Type', 'application/json')
        self.send_header('Content-Length', str(len(content)))
        self.end_headers()
        try:
            self.wfile.write(content)
        except OSError:
            pass  # the process was killed


def message(number, text):
    return {'message_id': number, 'date': int(time.time()), 'chat': CHAT, 'from': BOT, 'text': text}


def text(words):
    ids['update'] += 1
    update = {'message_id': ids['update'] + 5000, 'date': int(time.time()), 'chat': CHAT, 'from': PERSON, 'text': words}
    if words[0] == '/':
        update['entities'] = [{'type': 'bot_command', 'offset': 0, 'length': len(words)}]
    return {'update_id': ids['update'], 'message': update}


def question():
    return [line for line in said if line[3] and line[3].get('inline_keyboard')][-1]


def yes(asked):
    ids['update'] += 1
    button = asked[3]['inline_keyboard'][0][0]
    return {'update_id': ids['update'], 'callback_query': {
        'id': str(ids['update']), 'from': PERSON, 'chat_instance': '1', 'data': button['callback_data'],
        'message': {**message(asked[2], asked[1]), 'reply_markup': asked[3]},
    }}


def post(update):
    """Telegram repeats an update until the webhook answers 200."""
    for _ in range(4):
        try:
            request = urllib.request.Request('http://127.0.0.1:8400/', json.dumps(update).encode(), {
                'Content-Type': 'application/json', 'X-Telegram-Bot-Api-Secret-Token': 'secret',
            })
            if urllib.request.urlopen(request, timeout=20).status == 200:
                return
        except (OSError, urllib.error.HTTPError):
            pass
        time.sleep(0.2)


def at_once(*updates):
    threads = [threading.Thread(target=post, args=(update,)) for update in updates]
    for thread in threads:
        thread.start()
        time.sleep(0.02)
    for thread in threads:
        thread.join()


def talk(count='2', city='Paris'):
    for words in ('/start', count, city):
        post(text(words))


def usual():
    talk()
    post(yes(question()))


def text_twice():
    post(text('/start'))
    update = text('2')
    post(update)
    post(update)
    post(text('Paris'))
    post(yes(question()))


def button_twice():
    talk()
    update = yes(question())
    post(update)
    post(update)


def double_tap():
    talk()
    at_once(yes(question()), yes(question()))


def question_is_lost():
    post(text('/start'))
    faults.append(('City?', '502'))
    post(text('2'))


def last_word_is_lost():
    talk()
    faults.append(('Ordered', '502'))
    post(yes(question()))


def killed():
    post(text('/start'))
    faults.append(('City?', 'kill'))
    post(text('2'))


def two_messages():
    post(text('/start'))
    at_once(text('2'), text('Paris'))
    post(yes(question()))


def old_button():
    usual()
    asked = question()
    talk('5', 'Rome')
    post(yes(asked))


def heard(words):
    return sum(who == 'bot' and words in line for who, line, _, _ in said)


def once(orders):
    return orders == ['2 Paris'] and heard('Ordered 2 to Paris') == 1


def city_is_asked(orders):
    return heard('City?') > 0 and heard('Order 2 to 2?') == 0


CASES = [
    ('nothing fails', usual, once, 1),
    ('an answer comes twice', text_twice, once, 1),
    ('a press comes twice', button_twice, once, 1),
    ('a double tap', double_tap, once, 10),
    ('two messages at once', two_messages, once, 10),
    ('a question is not sent', question_is_lost, city_is_asked, 1),
    ('the last word is not sent', last_word_is_lost, once, 1),
    ('the process is killed', killed, city_is_asked, 3),
    ('a button of an old question', old_button, once, 1),
]


def php(library, command, later=0):
    return subprocess.run(
        ['docker', 'exec', '-e', f'LATER={later}', 'dialogs-bench', 'php', f'/bench/{library}/bot.php', command],
        capture_output=True, text=True, check=True,
    ).stdout


def install(library):
    os.makedirs(f'{WORK}/{library}', exist_ok=True)
    shutil.copy(f'{HERE}/{library}/composer.json', f'{WORK}/{library}/composer.json')
    subprocess.run(
        ['composer', 'update', '--no-interaction', '--quiet', '--no-scripts', '--ignore-platform-reqs'],
        cwd=f'{WORK}/{library}', check=True,
    )


def attempt(library, act):
    shutil.rmtree(RUN, ignore_errors=True)
    os.makedirs(RUN)
    said.clear()
    faults.clear()
    php(library, 'init')
    server = subprocess.Popen(
        ['docker', 'exec', '-e', 'PHP_CLI_SERVER_WORKERS=6', 'dialogs-bench', 'php', '-d', 'display_errors=0',
         '-S', '127.0.0.1:8400', f'/bench/{library}/bot.php'],
        stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL,
    )
    try:
        for _ in range(100):
            try:
                socket.create_connection(('127.0.0.1', 8400), 1).close()
                break
            except OSError:
                time.sleep(0.05)
        try:
            act()
        except IndexError:
            pass  # there is no question to answer
        php(library, 'tick', later=120)  # what works by the clock, two minutes later
        return php(library, 'orders').split('\n')[:-1]
    finally:
        subprocess.run(['pkill', '-9', '-f', '^php .*127.0.0.1:8400'])
        server.wait()



def main():
    libraries = sys.argv[1].split(',') if len(sys.argv) > 1 else ['ours', 'chatflow', 'nutgram']
    part = sys.argv[2] if len(sys.argv) > 2 else ''
    for library in libraries:
        install(library)
    subprocess.run(['docker', 'rm', '-f', 'dialogs-bench'], capture_output=True)
    # --pid host: the case with a killed process kills it from here
    subprocess.run([
        'docker', 'run', '-d', '--name', 'dialogs-bench', '--network', 'host', '--pid', 'host', '-v', f'{WORK}:/work',
        '-v', f'{HERE}:/bench:ro', '-v', f'{os.path.dirname(HERE)}:/dialogs:ro', 'php:8.4-cli', 'sleep', 'infinity',
    ], check=True, stdout=subprocess.DEVNULL)
    server = ThreadingHTTPServer(('127.0.0.1', 8300), Telegram)
    server.handle_error = lambda *arguments: None  # those of the killed
    threading.Thread(target=server.serve_forever, daemon=True).start()
    try:
        for library in libraries:
            for name, act, is_good, times in CASES:
                if part not in name:
                    continue
                good, bad = 0, None
                for _ in range(times):
                    orders = attempt(library, act)
                    if is_good(orders):
                        good += 1
                    else:
                        bad = (orders, [line[:2] for line in said])
                print(f'{library:10}{name:30}{good}/{times}', flush=True)
                if bad:
                    print('          orders:', bad[0], '| talk:', ' / '.join(f'{who}: {line}' for who, line in bad[1]))
    finally:
        subprocess.run(['docker', 'rm', '-f', 'dialogs-bench'], capture_output=True)


main()
