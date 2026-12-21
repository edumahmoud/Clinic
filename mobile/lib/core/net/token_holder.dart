/// Holds the bearer token the API client presents.
///
/// It exists so the client and the session can be built in either order without
/// either one owning the other.
class TokenHolder {
  String? token;

  Future<String?> read() async => token;
}
