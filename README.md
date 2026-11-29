# 카페XE

XE 관리자에서 카페를 분양하고 운영하는 `homepage` 모듈입니다. 이 저장소는 원저작자 NHN/XpressEngine의 카페XE 1.7.0.1을 바탕으로 한 XE 비공식 패치판입니다.

## 설치와 업데이트

1. 가상사이트 관리 기능을 포함한 [XE 코어 master](https://github.com/YJSoft/xe-core/tree/master)를 적용하고 관리자에서 모듈 업데이트를 실행합니다.
2. 이 저장소를 `modules/homepage`에 설치하고 [카페XE 확장 1.0.0](https://github.com/YJSoft/xe-cafe-dependencies/tree/v1.0.0)의 `layouts`와 `widgets`를 XE 설치 경로에 합칩니다.
3. 카페XE 모듈 업데이트 후 카페 허브의 MID와 분양 방식을 설정합니다. 기존 카페 주소와 사이트 번호는 계속 사용합니다.

최고관리자는 관리자 → 설정 → 가상사이트에서 카페를 찾고 카페XE 설정으로 이동할 수 있습니다. 카페 설정에서 기본 사이트나 다른 가상사이트의 게시판·페이지 등 서비스 모듈을 가져오고, 카페의 모듈을 기본 사이트로 내보낼 수 있습니다. 다른 사이트에서 가져올 때는 그 사이트의 VID 또는 도메인을 입력하세요.

## 저작권

원본 카페XE의 배포 고지와 저작권은 LICENSE, COPYRIGHT와 개별 파일에서 확인할 수 있습니다. 본체에 포함된 PC·모바일 스킨은 각각의 `skin.xml`에 GPL로 표기되어 있습니다. 이 포크의 PHP 호환성과 XE 가상사이트 연동 변경은 YJSoft에서 관리합니다. [카페XE 원본 자료](https://xe1.xpressengine.com/index.php?mid=download&package_id=18324168)
