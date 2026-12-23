<?php
class PasswordGeneratorComponent extends CakeObject {

  public $name = 'PasswordGenerator';

  /**
   * A random password.
   *
   * @param int $len - strength of the password in bytes, defaults to 16
   *
   * @return string the random bytes in base64, without the '=' at the end
   * */
  public function generate($len=16) {
    return rtrim(base64_encode(random_bytes($len)), '=');
  }
}
